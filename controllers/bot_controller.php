<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/telegram.php';
require_once __DIR__ . '/../includes/plate_helper.php';
require_once __DIR__ . '/../includes/notifications.php';
require_once __DIR__ . '/car_controller.php';
require_once __DIR__ . '/appointment_controller.php';
require_once __DIR__ . '/settlement_controller.php';

/**
 * کنترلر ربات تلگرام — ماشین حالت و هندلر دستورات.
 *
 * این فایل رویه‌ای (procedural) است و هماهنگ با سایر کنترلرهای پروژه.
 * توابع از طریق public/bot_poll.php فراخوانی می‌شوند.
 */

// ---------------------------------------------------------------
// ثابت‌های وضعیت ماشین حالت (state) مشتری
// ---------------------------------------------------------------
const TG_STATE_IDLE             = 'idle';
const TG_STATE_AWAITING_PHONE   = 'awaiting_phone';
const TG_STATE_AWAITING_CAR     = 'awaiting_car';     // انتخاب خودرو اگر چندتایی
const TG_STATE_AWAITING_SERVICE = 'awaiting_service'; // (فاز ۳)
const TG_STATE_AWAITING_DATE    = 'awaiting_date';    // (فاز ۳)
const TG_STATE_AWAITING_TIME    = 'awaiting_time';    // (فاز ۳)
const TG_STATE_AWAITING_CONFIRM= 'awaiting_confirm'; // (فاز ۳)

// ---------------------------------------------------------------
// نرمال‌سازی شماره موبایل
// تلگرام شماره را با کد کشور می‌دهد: +989121234567
// ما به فرمت محلی تبدیل می‌کنیم: 09121234567
// ---------------------------------------------------------------
function tgNormalizePhone(string $phone): string {
    $phone = trim($phone);
    // تبدیل ارقام فارسی/عربی به لاتین
    $phone = plateToLatin($phone);
    // حذف هر چیزی جز رقم
    $digits = preg_replace('/\D+/', '', $phone);

    // +98 912 123 4567 → 09121234567
    if (str_starts_with($digits, '0098')) {
        $digits = '0' . substr($digits, 4);
    } elseif (str_starts_with($digits, '98')) {
        $digits = '0' . substr($digits, 2);
    } elseif (str_starts_with($digits, '9') && strlen($digits) === 10) {
        // 9121234567 → 09121234567
        $digits = '0' . $digits;
    }
    // 09121234567 → همان
    return $digits;
}

// ---------------------------------------------------------------
// تشخیص ساعات کاری
// ---------------------------------------------------------------

/**
 * آیا الان در ساعات کاری هستیم؟ (بر اساس work_start / work_end در settings)
 */
function tgIsWorkHour(): bool {
    $start = tgSetting('work_start', '08:00');
    $end   = tgSetting('work_end', '20:00');
    $now   = date('H:i');
    return $now >= $start && $now < $end;
}

/**
 * پیام تعطیلی (وقتی لپتاپ/ربات خارج ساعات کاری فعال است)
 */
function tgClosedMessage(): string {
    return tgRenderTemplate('closed', [
        'shop_name'  => tgSetting('shop_name', 'کارواش'),
        'work_start' => tgSetting('work_start', '08:00'),
        'work_end'   => tgSetting('work_end', '20:00'),
    ]);
}

// ---------------------------------------------------------------
// مدیریت ادمین‌ها
// ---------------------------------------------------------------

function tgIsAdmin(int $chatId): bool {
    if (!isset($GLOBALS['pdo'])) return false;
    try {
        $stmt = $GLOBALS['pdo']->prepare('SELECT 1 FROM telegram_admins WHERE chat_id = ? AND is_active = 1');
        $stmt->execute([$chatId]);
        return $stmt->fetchColumn() !== false;
    } catch (Throwable $e) {
        error_log('tgIsAdmin error: ' . $e->getMessage());
        return false;
    }
}

function tgGetActiveAdmins(): array {
    if (!isset($GLOBALS['pdo'])) return [];
    try {
        $stmt = $GLOBALS['pdo']->query('SELECT chat_id FROM telegram_admins WHERE is_active = 1');
        $rows = $stmt ? $stmt->fetchAll() : [];
    } catch (Throwable $e) {
        return [];
    }
    return array_map('intval', array_column($rows, 'chat_id'));
}

/**
 * افزودن یک ادمین (با chat_id). برای /addadmin در فاز‌های بعدی یا پنل.
 */
function tgAddAdmin(int $chatId, ?int $userId = null, ?string $username = null): bool {
    if (!isset($GLOBALS['pdo'])) return false;
    try {
        $stmt = $GLOBALS['pdo']->prepare(
            'INSERT INTO telegram_admins (chat_id, user_id, username) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), username = VALUES(username), is_active = 1'
        );
        return $stmt->execute([$chatId, $userId, $username]);
    } catch (Throwable $e) {
        error_log('tgAddAdmin error: ' . $e->getMessage());
        return false;
    }
}

// ---------------------------------------------------------------
// مدیریت وضعیت چت (state machine)
// ---------------------------------------------------------------

function tgGetChat(int $chatId): ?array {
    if (!isset($GLOBALS['pdo'])) return null;
    try {
        $stmt = $GLOBALS['pdo']->prepare('SELECT * FROM telegram_chats WHERE chat_id = ?');
        $stmt->execute([$chatId]);
        $row = $stmt->fetch();
        return $row ?: null;
    } catch (Throwable $e) {
        error_log('tgGetChat error: ' . $e->getMessage());
        return null;
    }
}

function tgSetChatState(int $chatId, string $state, ?array $stateData = null): void {
    if (!isset($GLOBALS['pdo'])) return;
    try {
        $stmt = $GLOBALS['pdo']->prepare(
            'UPDATE telegram_chats SET state = ?, state_data = ? WHERE chat_id = ?'
        );
        $stmt->execute([
            $state,
            $stateData ? json_encode($stateData, JSON_UNESCAPED_UNICODE) : null,
            $chatId,
        ]);
    } catch (Throwable $e) {
        error_log('tgSetChatState error: ' . $e->getMessage());
    }
}

function tgUpsertChat(int $chatId, array $fields): bool {
    if (!isset($GLOBALS['pdo'])) return false;
    try {
        $cols = array_merge(['chat_id' => $chatId], $fields);
        $columns = array_keys($cols);
        $sql = 'INSERT INTO telegram_chats (' . implode(', ', array_map(fn($k) => "`$k`", $columns)) . ')
                VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')';

        $params = array_values($cols);
        $updates = [];
        foreach ($fields as $k => $v) {
            $updates[] = "`$k` = ?";
            $params[] = $v;
        }
        $sql .= ' ON DUPLICATE KEY UPDATE ' . (!empty($updates) ? implode(', ', $updates) : '`chat_id` = `chat_id`');

        $stmt = $GLOBALS['pdo']->prepare($sql);
        return $stmt->execute($params);
    } catch (Throwable $e) {
        error_log('tgUpsertChat error: ' . $e->getMessage());
        return false;
    }
}

// ---------------------------------------------------------------
// اتصال شماره موبایل به خودروهای ثبت‌شده
// ---------------------------------------------------------------

function tgPhoneLookupVariants(string $phone): array {
    $raw = trim($phone);
    $latin = plateToLatin($raw);
    $digits = preg_replace('/\D+/', '', $latin) ?: '';
    $normalized = tgNormalizePhone($phone);
    $variants = [$raw, $latin, $digits, $normalized];

    if (preg_match('/^09\d{9}$/', $normalized)) {
        $withoutZero = substr($normalized, 1);
        $variants[] = $withoutZero;
        $variants[] = '98' . $withoutZero;
        $variants[] = '+98' . $withoutZero;
        $variants[] = '0098' . $withoutZero;
    }

    $variants = array_map('trim', $variants);
    $variants = array_filter($variants, fn($v) => $v !== '');
    return array_values(array_unique($variants));
}

/**
 * جستجوی خودروهای متعلق به یک شماره موبایل.
 * @return array لیست خودروها
 */
function tgFindCarsByPhone(string $phone): array {
    if (!isset($GLOBALS['pdo'])) return [];
    try {
        $variants = tgPhoneLookupVariants($phone);
        if (!empty($variants)) {
            $placeholders = implode(',', array_fill(0, count($variants), '?'));
            $stmt = $GLOBALS['pdo']->prepare(
                "SELECT * FROM cars WHERE phone_number IN ($placeholders) ORDER BY registration_date DESC"
            );
            $stmt->execute($variants);
            $rows = $stmt->fetchAll() ?: [];
            if (!empty($rows)) return $rows;
        }

        $target = tgNormalizePhone($phone);
        if ($target === '') return [];
        $stmt = $GLOBALS['pdo']->query(
            'SELECT * FROM cars WHERE phone_number IS NOT NULL AND phone_number <> "" ORDER BY registration_date DESC'
        );
        $rows = $stmt ? $stmt->fetchAll() : [];
        $matched = [];
        foreach ($rows as $row) {
            if (tgNormalizePhone((string)($row['phone_number'] ?? '')) === $target) {
                $matched[] = $row;
            }
        }
        return $matched;
    } catch (Throwable $e) {
        error_log('tgFindCarsByPhone error: ' . $e->getMessage());
        return [];
    }
}

// ---------------------------------------------------------------
// صفحه‌های اصلی پیام
// ---------------------------------------------------------------

/**
 * متن منوی اصلی مشتری
 */
function tgMainMenuText(array $chat): string {
    $name = tgSetting('shop_name', 'کارواش');
    $fn = $chat['first_name'] ?? '';
    $greeting = $fn ? "سلام {$fn} 👋" : 'سلام 👋';
    $text = "{$greeting}\nبه ربات {$name} خوش آمدید.\n\n"
          . "از منوی زیر انتخاب کنید یا یکی از دستورات زیر را بفرستید:\n\n"
          . "📖 /help — راهنمای دستورات\n"
          . "👤 /start — شروع/نمایش منو";
    if (empty($chat['car_id'])) {
        $text .= "\n\n✅ شماره موبایل شما تأیید شده است."
              . "\n⚠️ هنوز خودرویی با این شماره در سیستم ثبت نشده یا به ربات وصل نشده است."
              . "\n\nبعد از ثبت خودرو در پذیرش کارواش، /start را بفرستید تا منوی کامل فعال شود."
              . "\n\n🚗 /mycars — بررسی خودروهای ثبت‌شده"
              . "\n📅 /book — راهنمای رزرو نوبت";
    } else {
        $text .= "\n"
              . "📋 /status — وضعیت خودروی در حال شستشو\n"
              . "🚗 /mycars — خودروهای ثبت‌شده شما\n"
              . "📅 /book — رزرو نوبت\n"
              . "📋 /mybookings — نوبت‌های آینده شما\n"
              . "❌ /cancel — لغو آخرین نوبت";
    }
    // اگر ادمین است، دستورات ادمین را هم اضافه کن
    if (tgIsAdmin((int)($chat['chat_id'] ?? 0))) {
        $text .= "\n\n─────────────\n🔧 دستورات ادمین:\n"
              . "📊 /stats | 📋 /today | 🟡 /queue | 💰 /revenue\n"
              . "👥 /admins | 🔧 /admin (پنل ادمین)";
    }
    return $text;
}

function tgCarRequiredMessage(): string {
    return "✅ شماره موبایل شما تأیید شده است، اما هنوز خودرویی برای این شماره در سیستم ثبت نشده یا انتخاب نشده است.\n\n"
         . "لطفاً خودرو را در پذیرش کارواش ثبت کنید و سپس /start را بفرستید تا منوی کامل فعال شود.";
}

function tgSendCarRequiredMessage(int $chatId, ?array $chat): void {
    if (!$chat || empty($chat['phone_number'])) {
        tgSendMessage($chatId, "ابتدا شماره موبایل خود را تأیید کنید (/start).", tgMainMenuKeyboard($chat));
        return;
    }
    tgSendMessage($chatId, tgCarRequiredMessage(), tgMainMenuKeyboard($chat));
}

/**
 * کیبورد منوی اصلی مشتری (inline)
 */
function tgMainMenuKeyboard(?array $chat = null): array {
    if ($chat && !empty($chat['phone_number']) && empty($chat['car_id'])) {
        return tgInlineKeyboard([
            [['text' => '🚗 بررسی خودروهای من', 'callback_data' => 'mycars']],
            [['text' => '📅 رزرو نوبت', 'callback_data' => 'book'],
             ['text' => '📖 راهنما', 'callback_data' => 'help']],
            [['text' => '🔁 ارسال دوباره شماره', 'callback_data' => 'verify_phone']],
        ]);
    }

    return tgInlineKeyboard([
        [['text' => '📋 وضعیت خودرو', 'callback_data' => 'status'],
         ['text' => '🚗 خودروهای من', 'callback_data' => 'mycars']],
        [['text' => '📅 رزرو نوبت', 'callback_data' => 'book'],
         ['text' => '📋 نوبت‌های من', 'callback_data' => 'mybookings']],
        [['text' => '❌ لغو نوبت', 'callback_data' => 'cancel'],
         ['text' => '📖 راهنما', 'callback_data' => 'help']],
    ]);
}

/**
 * کیبورد درخواست شماره موبایل (request_contact)
 */
function tgPhoneRequestKeyboard(): array {
    return tgReplyKeyboard([
        [['text' => '📱 ارسال شماره موبایل', 'request_contact' => true]],
    ]);
}

function tgLooksLikePhoneText(string $text): bool {
    return preg_match('/^09\d{9}$/', tgNormalizePhone($text)) === 1;
}

// ---------------------------------------------------------------
// دیسپچر اصلی — از bot_poll.php فراخوانی می‌شود
// ---------------------------------------------------------------

/**
 * مدت زمان انقضای حالت (دقیقه). اگر کاربر این مدت در یک حالت غیر idle بماند،
 * state به idle ریست می‌شود تا از گیر کردن در وسط جریان رزرو جلوگیری شود.
 */
const TG_STATE_TIMEOUT_MINUTES = 30;

/**
 * بررسی و ریست state‌های منقضی‌شده.
 * اگر chat در حالت غیر idle باشد و updated_at قدیمی‌تر از timeout باشد، به idle برمی‌گردد.
 */
function tgCheckStateTimeout(int $chatId, ?array $chat): void {
    if (!$chat) return;
    $state = $chat['state'] ?? TG_STATE_IDLE;
    if ($state === TG_STATE_IDLE) return;
    if (!isset($GLOBALS['pdo'])) return;

    $updatedAt = $chat['updated_at'] ?? null;
    if (!$updatedAt) return;

    try {
        $ageMinutes = (int)((time() - strtotime($updatedAt)) / 60);
        if ($ageMinutes > TG_STATE_TIMEOUT_MINUTES) {
            tgSetChatState($chatId, TG_STATE_IDLE);
        }
    } catch (Throwable $e) {
        // ignore
    }
}

function tgHandleUpdate(array $update): void {
    // لاگ ورودی
    if (isset($update['message']['chat']['id'])) {
        $chatId = (int)$update['message']['chat']['id'];
        tgLogMessage(
            $chatId,
            'in',
            $update['message']['text'] ?? $update['message']['contact']['phone_number'] ?? null,
            $update
        );
        tgCheckStateTimeout($chatId, tgGetChat($chatId));
    } elseif (isset($update['callback_query']['message']['chat']['id'])) {
        $chatId = (int)$update['callback_query']['message']['chat']['id'];
        tgLogMessage(
            $chatId,
            'in',
            $update['callback_query']['data'] ?? null,
            $update
        );
        tgCheckStateTimeout($chatId, tgGetChat($chatId));
    }

    if (isset($update['message'])) {
        tgHandleMessage($update['message']);
    } elseif (isset($update['callback_query'])) {
        tgHandleCallbackQuery($update['callback_query']);
    }
}

// ---------------------------------------------------------------
// هندلر پیام‌های متنی / contact
// ---------------------------------------------------------------

function tgHandleMessage(array $msg): void {
    $chatId = (int)($msg['chat']['id'] ?? 0);
    if (!$chatId) return;
    $text = trim((string)($msg['text'] ?? ''));
    $chat = tgGetChat($chatId);

    // --- ۰) بررسی کاربر مسدود (is_active = 0) — به جز /start که هنوز ثبت نشده ---
    if ($chat && (int)($chat['is_active'] ?? 1) === 0 && !tgIsAdmin($chatId)) {
        tgSendMessage($chatId, "⛔ حساب شما در ربات مسدود شده است.\n\nبرای پیگیری با پشتیبانی تماس بگیرید.", tgRemoveKeyboard());
        return;
    }

    // --- ۱) اگر contact (شماره موبایل) ارسال شده، احراز هویت ---
    if (isset($msg['contact']['phone_number'])) {
        tgHandleContact($chatId, $msg['contact'], $msg['from'] ?? [], $chat);
        return;
    }

    // --- ۲) دستور /start ---
    if ($text === '/start' || $text === '/menu' || $text === 'شروع' || $text === 'منو') {
        tgHandleStart($chatId, $msg['from'] ?? [], $chat);
        return;
    }

    // --- ۲.۵) سوییچ به حالت ادمین ---
    if ($text === '/admin' || $text === 'پنل ادمین' || $text === '🔧 پنل ادمین') {
        if (tgIsAdmin($chatId)) {
            tgSendMessage($chatId, tgAdminWelcomeText(), tgAdminKeyboard());
        } else {
            tgSendMessage($chatId, "شما ادمین نیستید.");
        }
        return;
    }

    // --- ۲.۶) سوییچ به حالت مشتری ---
    if ($text === '/customer' || $text === 'حالت مشتری' || $text === '👤 حالت مشتری') {
        if (tgIsAdmin($chatId)) {
            $updated = tgGetChat($chatId);
            if ($updated) tgSendMessage($chatId, "👤 به حالت مشتری سوییچ شدید.", tgMainMenuKeyboard($updated));
        }
        return;
    }

    // --- ۳) /help ---
    if ($text === '/help' || $text === 'راهنما') {
        tgHandleHelp($chatId, $chat);
        return;
    }

    // --- اگر کاربر هنوز احراز هویت نشده، درخواست شماره ---
    if (!$chat || empty($chat['phone_number'])) {
        if ($text !== '' && tgLooksLikePhoneText($text)) {
            tgHandlePhoneNumber($chatId, $text, $msg['from'] ?? [], $chat);
            return;
        }
        // برای هر پیام متنی قبل از احراز هویت، دوباره درخواست شماره بده
        tgHandleStart($chatId, $msg['from'] ?? [], $chat);
        return;
    }

    // --- کاربر احراز هویت شده است ---
    // --- ۴) /status ---
    if ($text === '/status' || $text === 'وضعیت' || $text === '📋 وضعیت خودرو') {
        tgHandleStatus($chatId, $chat);
        return;
    }

    // --- ۵) /mycars ---
    if ($text === '/mycars' || $text === 'خودروهای من' || $text === '🚗 خودروهای من') {
        tgHandleMyCars($chatId, $chat);
        return;
    }

    // --- ۶) /book — رزرو نوبت ---
    if ($text === '/book' || $text === 'رزرو' || $text === '📅 رزرو نوبت') {
        tgHandleBook($chatId, $chat);
        return;
    }

    // --- ۷) /cancel — لغو آخرین نوبت pending ---
    if ($text === '/cancel' || $text === 'لغو نوبت' || $text === '❌ لغو نوبت') {
        tgHandleCancelBooking($chatId, $chat);
        return;
    }

    // --- ۸) /mybookings — لیست نوبت‌های آینده ---
    if ($text === '/mybookings' || $text === 'نوبت‌های من' || $text === '📋 نوبت‌های من') {
        tgHandleMyBookings($chatId, $chat);
        return;
    }

    // --- دستورات ادمین ---
    if (tgIsAdmin($chatId)) {
        if ($text === '/stats' || $text === 'آمار' || $text === '📊 آمار') {
            tgAdminStats($chatId);
            return;
        }
        if ($text === '/queue' || $text === 'صف' || $text === '🟡 صف') {
            tgAdminQueue($chatId);
            return;
        }
        if ($text === '/today' || $text === 'بازدیدهای امروز' || $text === '📋 بازدیدهای امروز') {
            tgAdminToday($chatId);
            return;
        }
        if ($text === '/revenue' || $text === 'درآمد' || $text === '💰 درآمد') {
            tgAdminRevenue($chatId);
            return;
        }
        if ($text === '/admins' || $text === 'لیست ادمین‌ها' || $text === '👥 ادمین‌ها') {
            tgAdminListAdmins($chatId);
            return;
        }
        if ($text === '/admin' || $text === 'پنل ادمین' || $text === '🔧 پنل ادمین') {
            tgAdminMenu($chatId);
            return;
        }
        // /addadmin CHAT_ID
        if (str_starts_with($text, '/addadmin ')) {
            $arg = trim(substr($text, 10));
            $targetChatId = (int)$arg;
            if ($targetChatId > 0) {
                tgAdminAddAdmin($chatId, $targetChatId);
            } else {
                tgSendMessage($chatId, "⚠️ فرمت: `/addadmin CHAT_ID`", null, 'Markdown');
            }
            return;
        }
        // /deladmin CHAT_ID
        if (str_starts_with($text, '/deladmin ')) {
            $arg = trim(substr($text, 10));
            $targetChatId = (int)$arg;
            if ($targetChatId > 0) {
                tgAdminDelAdmin($chatId, $targetChatId);
            } else {
                tgSendMessage($chatId, "⚠️ فرمت: `/deladmin CHAT_ID`", null, 'Markdown');
            }
            return;
        }
    }

    // --- پیام نامشخص → نمایش منو ---
    tgSendMessage($chatId, "دستور نامشخص است. /help را برای راهنما بفرستید.", tgMainMenuKeyboard($chat));
}

// ---------------------------------------------------------------
// هندلر /start
// ---------------------------------------------------------------

function tgHandleStart(int $chatId, array $from, ?array $chat): void {
    // ثبت/به‌روزرسانی اطلاعات اولیه چت
    tgUpsertChat($chatId, [
        'username'   => $from['username'] ?? null,
        'first_name' => $from['first_name'] ?? null,
        'is_active'  => 1,
    ]);

    // اگر تعطیل است
    if (!tgIsWorkHour()) {
        tgSendMessage($chatId, tgClosedMessage());
        // حتی در حالت تعطیل، اگر احراز هویت نشده، کیبورد شماره ندهیم (تا بعد از باز شدن ساعات)
        return;
    }

    // اگر قبلاً احراز هویت شده
    if ($chat && !empty($chat['phone_number'])) {
        // اگر ادمین است، کیبورد ادمین نشان بده
        if (tgIsAdmin($chatId)) {
            tgSendMessage($chatId, tgAdminWelcomeText(), tgAdminKeyboard());
            return;
        }
        tgSendMessage($chatId, tgMainMenuText($chat), tgMainMenuKeyboard($chat));
        return;
    }

    // درخواست شماره موبایل
    $name = tgSetting('shop_name', 'کارواش');
    $text = tgRenderTemplate('welcome', ['shop_name' => $name]);
    tgSendMessage($chatId, $text, tgPhoneRequestKeyboard());
    tgSetChatState($chatId, TG_STATE_AWAITING_PHONE);
}

// ---------------------------------------------------------------
// هندلر /help
// ---------------------------------------------------------------

function tgHandleHelp(int $chatId, ?array $chat): void {
    $text = "📖 راهنمای ربات کارواش\n\n"
          . "شما می‌توانید با ارسال دستورات زیر با ربات کار کنید:\n\n"
          . "👤 /start — شروع و نمایش منو\n"
          . "📖 /help — این راهنما\n"
          . "📋 /status — وضعیت آخرین خودروی در حال شستشو\n"
          . "🚗 /mycars — لیست خودروهای ثبت‌شده شما\n"
          . "📅 /book — رزرو نوبت جدید\n"
          . "📋 /mybookings — نوبت‌های آینده شما\n"
          . "❌ /cancel — لغو آخرین نوبت pending\n\n"
          . "وضعیت‌هایی که در /status می‌بینید:\n"
          . "🟡 در صف انتظار\n"
          . "🔵 در حال شستشو\n"
          . "✅ آماده تحویل\n"
          . "✅ تحویل داده شد\n\n"
          . "📌 نکته: نوبت‌های رزرو شده باید توسط اپراتور کارواش تأیید شوند.";
    tgSendMessage($chatId, $text, tgMainMenuKeyboard($chat));
}

// ---------------------------------------------------------------
// هندلر دریافت شماره موبایل (contact)
// ---------------------------------------------------------------

function tgHandleContact(int $chatId, array $contact, array $from, ?array $chat): void {
    tgHandlePhoneNumber($chatId, $contact['phone_number'] ?? '', $from, $chat);
}

function tgHandlePhoneNumber(int $chatId, string $rawPhone, array $from, ?array $chat): void {
    $phone = tgNormalizePhone($rawPhone);
    if (!tgLooksLikePhoneText($phone)) {
        tgSendMessage($chatId, "شماره موبایل نامعتبر است. لطفاً دوباره /start را بفرستید.", tgPhoneRequestKeyboard());
        return;
    }

    // ثبت شماره و تأیید. با ارسال مجدد شماره، خودروی قبلی پاک می‌شود تا اتصال اشتباه باقی نماند.
    $saved = tgUpsertChat($chatId, [
        'phone_number' => $phone,
        'car_id'       => null,
        'verified_at'  => date('Y-m-d H:i:s'),
        'username'     => $from['username'] ?? ($chat['username'] ?? null),
        'first_name'   => $from['first_name'] ?? ($chat['first_name'] ?? null),
        'is_active'    => 1,
        'state'        => TG_STATE_IDLE,
        'state_data'   => null,
    ]);
    if (!$saved) {
        tgSendMessage($chatId, "⚠️ شماره دریافت شد، اما در ثبت اطلاعات ربات خطا رخ داد. لطفاً بخش نگهداری سیستم را بررسی کنید.", tgPhoneRequestKeyboard());
        return;
    }

    // پیدا کردن خودروهای این شماره
    $cars = tgFindCarsByPhone($phone);

    if (empty($cars)) {
        $text = "✅ شماره شما ({$phone}) تأیید شد.\n\n"
              . "⚠️ هنوز هیچ خودرویی با این شماره در سیستم ثبت نشده است.\n\n"
              . "بعد از ثبت خودرو در پذیرش کارواش، منوی کامل ربات برای شما فعال می‌شود.";
        tgSendMessage($chatId, $text, tgRemoveKeyboard());
        $updated = tgGetChat($chatId) ?: ['chat_id' => $chatId, 'phone_number' => $phone, 'first_name' => $from['first_name'] ?? null];
        tgSendMessage($chatId, tgMainMenuText($updated), tgMainMenuKeyboard($updated));
        return;
    }

    // اگر فقط یک خودرو داشت، مستقیماً انتخاب کن
    if (count($cars) === 1) {
        $car = $cars[0];
        if (!tgLinkChatToCar($chatId, (int)$car['car_id'])) {
            tgSendMessage($chatId, "⚠️ شماره تأیید شد، اما اتصال خودرو به ربات ثبت نشد. لطفاً دوباره شماره را ارسال کنید.", tgPhoneRequestKeyboard());
            return;
        }
        $plate = $car['plate_number'] ?? '';
        $text = "✅ شماره شما تأیید شد.\n\n"
              . "🚗 خودروی شما: «{$plate}» ({$car['model']})\n\n"
              . "از این پس وضعیت شستشوی این خودرو را دریافت خواهید کرد.";
        tgSendMessage($chatId, $text, tgRemoveKeyboard());
        $updated = tgGetChat($chatId);
        if ($updated) tgSendMessage($chatId, tgMainMenuText($updated), tgMainMenuKeyboard($updated));
        tgSetChatState($chatId, TG_STATE_IDLE);
        return;
    }

    // چند خودرو — انتخاب
    tgSetChatState($chatId, TG_STATE_AWAITING_CAR);
    $rows = [];
    foreach ($cars as $c) {
        $rows[] = [['text' => ($c['plate_number'] ?? '') . ' — ' . ($c['model'] ?? ''), 'callback_data' => 'car:' . $c['car_id']]];
    }
    $text = "✅ شماره شما تأیید شد.\n\n"
          . "چند خودرو با این شماره ثبت شده است. لطفاً خودروی مورد نظر را انتخاب کنید:";
    tgSendMessage($chatId, $text, tgInlineKeyboard($rows));
}

/**
 * اتصال chat_id به یک car_id
 */
function tgLinkChatToCar(int $chatId, int $carId): bool {
    if (!isset($GLOBALS['pdo'])) return false;
    try {
        $stmt = $GLOBALS['pdo']->prepare('UPDATE telegram_chats SET car_id = ? WHERE chat_id = ?');
        return $stmt->execute([$carId, $chatId]);
    } catch (Throwable $e) {
        error_log('tgLinkChatToCar error: ' . $e->getMessage());
        return false;
    }
}

// ---------------------------------------------------------------
// هندلر callback‌ها (دکمه‌های شیشه‌ای)
// ---------------------------------------------------------------

function tgHandleCallbackQuery(array $cq): void {
    $chatId = (int)($cq['message']['chat']['id'] ?? 0);
    $messageId = (int)($cq['message']['message_id'] ?? 0);
    $data = $cq['data'] ?? '';
    $cqId = $cq['id'] ?? '';
    if (!$chatId) return;

    // حذف حالت loading روی دکمه
    tgAnswerCallback($cqId);

    $chat = tgGetChat($chatId);

    // --- مسیرهای رزرو نوبت (فاز ۳) ---
    // تمام callback‌های مربوط به رزرو: srv:, date:, time:, srv_done, confirm_booking,
    // cancel_booking, book_back_service, book_back_date, noop
    if (str_starts_with($data, 'srv:') ||
        str_starts_with($data, 'date:') ||
        str_starts_with($data, 'time:') ||
        in_array($data, ['srv_done', 'confirm_booking', 'cancel_booking', 'book_back_service', 'book_back_date', 'noop'], true)) {
        tgHandleBookCallback($chatId, $messageId, $data, $chat);
        return;
    }

    // انتخاب خودرو (در حالت AWAITING_CAR)
    if (str_starts_with($data, 'car:')) {
        $carId = (int)substr($data, 4);
        if ($chat && ($chat['state'] ?? '') === TG_STATE_AWAITING_CAR) {
            if (!tgLinkChatToCar($chatId, $carId)) {
                tgSendMessage($chatId, "⚠️ اتصال خودرو به ربات ثبت نشد. لطفاً دوباره شماره را ارسال کنید.", tgPhoneRequestKeyboard());
                return;
            }
            $car = getCarById($carId);
            $plate = $car['plate_number'] ?? '';
            tgSendMessage($chatId, "🚗 خودروی «{$plate}» انتخاب شد.

از این پس وضعیت این خودرو را دریافت خواهید کرد.", tgRemoveKeyboard());
            $updated = tgGetChat($chatId);
            if ($updated) tgSendMessage($chatId, tgMainMenuText($updated), tgMainMenuKeyboard($updated));
            tgSetChatState($chatId, TG_STATE_IDLE);
        }
        return;
    }


    // منوی اصلی
    if ($data === 'status') {
        tgHandleStatus($chatId, $chat);
        return;
    }
    if ($data === 'mycars') {
        tgHandleMyCars($chatId, $chat);
        return;
    }
    if ($data === 'book') {
        tgHandleBook($chatId, $chat);
        return;
    }
    if ($data === 'mybookings') {
        tgHandleMyBookings($chatId, $chat);
        return;
    }
    if ($data === 'cancel') {
        tgHandleCancelBooking($chatId, $chat);
        return;
    }
    if ($data === 'help') {
        tgHandleHelp($chatId, $chat);
        return;
    }
    if ($data === 'verify_phone') {
        tgSendMessage($chatId, "برای اتصال خودرو، شماره موبایل خود را با دکمه زیر ارسال کنید.", tgPhoneRequestKeyboard());
        tgSetChatState($chatId, TG_STATE_AWAITING_PHONE);
        return;
    }
    if ($data === 'main_menu') {
        $updated = tgGetChat($chatId);
        if ($updated) {
            if (tgIsAdmin($chatId)) {
                tgSendMessage($chatId, tgAdminWelcomeText(), tgAdminKeyboard());
            } else {
                tgSendMessage($chatId, tgMainMenuText($updated), tgMainMenuKeyboard($updated));
            }
        }
        return;
    }
    // --- دستورات ادمین از طریق callback ---
    if (tgIsAdmin($chatId)) {
        if ($data === 'admin_stats') { tgAdminStats($chatId); return; }
        if ($data === 'admin_today') { tgAdminToday($chatId); return; }
        if ($data === 'admin_queue') { tgAdminQueue($chatId); return; }
        if ($data === 'admin_revenue') { tgAdminRevenue($chatId); return; }
        if ($data === 'admin_admins') { tgAdminListAdmins($chatId); return; }
        if ($data === 'admin_menu') { tgSendMessage($chatId, tgAdminWelcomeText(), tgAdminKeyboard()); return; }
        if ($data === 'switch_customer_mode') {
            $updated = tgGetChat($chatId);
            if ($updated) tgSendMessage($chatId, "👤 به حالت مشتری سوییچ شدید.\n\n" . tgMainMenuText($updated), tgMainMenuKeyboard($updated));
            return;
        }
        // --- تاریخچه صفحه‌بندی شده وضعیت (فاز ۵) ---
        if (str_starts_with($data, 'history:')) {
            tgHandleStatusPage($chatId, $chat, $data);
            return;
        }
    }
}

// ---------------------------------------------------------------
// هندلر /status — وضعیت آخرین بازدید (شستشوی) خودروی کاربر
// ---------------------------------------------------------------

function tgHandleStatus(int $chatId, ?array $chat): void {
    if (!$chat || empty($chat['car_id'])) {
        tgSendCarRequiredMessage($chatId, $chat);
        return;
    }
    $carId = (int)$chat['car_id'];
    tgShowStatusPage($chatId, $carId, 1, $chat);
}

/**
 * نمایش یک صفحه از تاریخچه بازدیدها (۵ مورد در هر صفحه).
 * صفحه ۱ = آخرین بازدید به‌صورت مفصل + ۴ مورد بعدی خلاصه.
 * صفحات بعد = ادامه تاریخچه.
 */
function tgShowStatusPage(int $chatId, int $carId, int $page, ?array $chat): void {
    if (!isset($GLOBALS['pdo'])) return;
    $perPage = 5;
    $page = max(1, $page);
    $offset = ($page - 1) * $perPage;

    try {
        $stmt = $GLOBALS['pdo']->prepare(
            'SELECT v.*, GROUP_CONCAT(s.service_name SEPARATOR "، ") AS services
             FROM car_visits v
             LEFT JOIN visit_services vs ON vs.visit_id = v.visit_id
             LEFT JOIN services s ON s.service_id = vs.service_id
             WHERE v.car_id = ?
             GROUP BY v.visit_id
             ORDER BY v.visit_date DESC, v.visit_id DESC
             LIMIT ? OFFSET ?'
        );
        $stmt->bindValue(1, $carId, PDO::PARAM_INT);
        $stmt->bindValue(2, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(3, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $visits = $stmt->fetchAll();

        // تعداد کل برای صفحه‌بندی
        $stmtCount = $GLOBALS['pdo']->prepare('SELECT COUNT(*) FROM car_visits WHERE car_id = ?');
        $stmtCount->execute([$carId]);
        $total = (int)$stmtCount->fetchColumn();
    } catch (Throwable $e) {
        error_log('tgShowStatusPage error: ' . $e->getMessage());
        $visits = [];
        $total = 0;
    }

    if (empty($visits)) {
        tgSendMessage($chatId, "هیچ بازدیدی برای خودروی شما ثبت نشده است.", tgMainMenuKeyboard($chat));
        return;
    }

    $statusMap = [
        'waiting'     => '🟡 در صف انتظار',
        'in_progress' => '🔵 در حال شستشو',
        'ready'       => '✅ آماده تحویل',
        'delivered'   => '✅ تحویل داده شد',
        'canceled'    => '❌ لغو شد',
    ];

    $car = getCarById($carId);
    $plate = $car['plate_number'] ?? '';

    $text = "📋 تاریخچه بازدیدهای خودرو\n\n";
    $text .= "🚗 پلاک: {$plate}\n";
    $text .= "─────────────\n\n";

    $i = $offset + 1;
    foreach ($visits as $visit) {
        $st = $visit['status'] ?? 'waiting';
        $label = $statusMap[$st] ?? '❓';
        $date = tgJdate($visit['visit_date'] ?? null);
        $services = $visit['services'] ?? '—';
        $total_cost = (int)($visit['total_cost'] ?? 0);
        $totalFmt = number_format($total_cost) . ' ت';

        $text .= "{$i}. {$label}\n";
        $text .= "   📅 {$date}\n";
        $text .= "   🛠 {$services}\n";
        $text .= "   💰 {$totalFmt}\n";

        // برای اولین بازدید (آخرین بازدید)، جزئیات بیشتر
        if ($i === 1) {
            if (!empty($visit['estimated_completion_time'])) {
                $eta = $visit['estimated_completion_time'];
                if (strlen($eta) > 5) $eta = substr($eta, 11, 5);
                $text .= "   ⏰ زمان تخمینی: {$eta}\n";
            }
            if (!empty($visit['lane_number'])) {
                $text .= "   🔢 لاین: {$visit['lane_number']}";
                if (!empty($visit['queue_position'])) $text .= " - موقع {$visit['queue_position']}";
                $text .= "\n";
            }
        }
        $text .= "\n";
        $i++;
    }

    // اطلاعات صفحه‌بندی
    $totalPages = (int)ceil($total / $perPage);
    $text .= "─────────────\n";
    $text .= "📄 صفحه {$page} از {$totalPages} (مجموع {$total} بازدید)";

    // کیبورد صفحه‌بندی
    $rows = [];
    $navRow = [];
    if ($page > 1) {
        $navRow[] = ['text' => '⬅️ قبلی', 'callback_data' => 'history:' . ($page - 1)];
    }
    if ($page < $totalPages) {
        $navRow[] = ['text' => 'بعدی ➡️', 'callback_data' => 'history:' . ($page + 1)];
    }
    if (!empty($navRow)) $rows[] = $navRow;
    $rows[] = [['text' => '🔙 منوی اصلی', 'callback_data' => 'main_menu']];
    $kb = tgInlineKeyboard($rows);

    tgSendMessage($chatId, $text, $kb);
}

/**
 * هندلر callback صفحه‌بندی تاریخچه.
 */
function tgHandleStatusPage(int $chatId, ?array $chat, string $data): void {
    if (!$chat || empty($chat['car_id'])) {
        tgSendCarRequiredMessage($chatId, $chat);
        return;
    }
    if ($data === 'history:menu' || $data === 'main_menu') {
        $updated = tgGetChat($chatId);
        if ($updated) {
            if (tgIsAdmin($chatId)) {
                tgSendMessage($chatId, tgAdminWelcomeText(), tgAdminKeyboard());
            } else {
                tgSendMessage($chatId, tgMainMenuText($updated), tgMainMenuKeyboard($updated));
            }
        }
        return;
    }
    $page = (int)substr($data, 8); // بعد از "history:"
    if ($page < 1) $page = 1;
    tgShowStatusPage($chatId, (int)$chat['car_id'], $page, $chat);
}

// ---------------------------------------------------------------
// هندلر /mycars — لیست خودروهای ثبت‌شده کاربر
// ---------------------------------------------------------------

function tgHandleMyCars(int $chatId, ?array $chat): void {
    if (!$chat || empty($chat['phone_number'])) {
        tgSendMessage($chatId, "ابتدا شماره موبایل خود را تأیید کنید (/start).", tgMainMenuKeyboard($chat));
        return;
    }
    $cars = tgFindCarsByPhone($chat['phone_number']);
    if (empty($cars)) {
        tgSendMessage($chatId, "شماره شما تأیید شده، اما هنوز خودرویی با این شماره ثبت نشده است. بعد از ثبت خودرو در پذیرش، /start را بفرستید.", tgMainMenuKeyboard($chat));
        return;
    }
    $text = "🚗 خودروهای ثبت‌شده شما:\n\n";
    $i = 1;
    $currentCarId = (int)($chat['car_id'] ?? 0);
    foreach ($cars as $c) {
        $plate = $c['plate_number'] ?? '';
        $model = $c['model'] ?? '';
        $mark = ((int)$c['car_id'] === $currentCarId) ? ' ✅ (فعالی)' : '';
        $text .= "{$i}. {$plate} — {$model}{$mark}\n";
        $i++;
    }
    $text .= "\nبرای تغییر خودروی فعال، با پشتیبانی در تماس باشید.";
    tgSendMessage($chatId, $text, tgMainMenuKeyboard($chat));
}

// ---------------------------------------------------------------
// هندلرهای ادمین (فاز ۴ — پایه برای فاز ۱)
// ---------------------------------------------------------------

function tgAdminStats(int $chatId): void {
    if (!isset($GLOBALS['pdo'])) return;
    try {
        // KPI امروز (مشابه api_dashboard)
        $today = date('Y-m-d');
        $inQueue = $GLOBALS['pdo']->query("SELECT COUNT(*) FROM car_visits WHERE status IN('waiting','in_progress') AND DATE(visit_date)='{$today}'")->fetchColumn();
        $ready   = $GLOBALS['pdo']->query("SELECT COUNT(*) FROM car_visits WHERE status='ready' AND DATE(visit_date)='{$today}'")->fetchColumn();
        $totalToday = $GLOBALS['pdo']->query("SELECT COUNT(*) FROM car_visits WHERE DATE(visit_date)='{$today}'")->fetchColumn();
        $income  = $GLOBALS['pdo']->query("SELECT COALESCE(SUM(amount),0) FROM visit_payments WHERE DATE(payment_date)='{$today}'")->fetchColumn();

        $text = "📊 آمار امروز (" . tgJdate($today) . ")\n\n"
              . "🚗 تعداد بازدید امروز: {$totalToday}\n"
              . "🟡 در صف/در حال انجام: {$inQueue}\n"
              . "✅ آماده تحویل: {$ready}\n"
              . "💰 درآمد امروز: " . number_format((int)$income) . ' تومان';
        tgSendMessage($chatId, $text);
    } catch (Throwable $e) {
        error_log('tgAdminStats error: ' . $e->getMessage());
        tgSendMessage($chatId, 'خطا در دریافت آمار.');
    }
}

function tgAdminQueue(int $chatId): void {
    if (!isset($GLOBALS['pdo'])) return;
    try {
        $today = date('Y-m-d');
        $stmt = $GLOBALS['pdo']->prepare(
            "SELECT v.*, c.plate_number, c.model
             FROM car_visits v
             LEFT JOIN cars c ON c.car_id = v.car_id
             WHERE v.status IN ('waiting','in_progress','ready') AND DATE(v.visit_date) = ?
             ORDER BY v.lane_number, v.queue_position"
        );
        $stmt->execute([$today]);
        $rows = $stmt->fetchAll();
        if (empty($rows)) {
            tgSendMessage($chatId, ' صف امروز خالی است. ✅');
            return;
        }
        $statusIcon = ['waiting'=>'🟡','in_progress'=>'🔵','ready'=>'✅'];
        $text = "📋 صف امروز (" . tgJdate($today) . "):\n\n";
        foreach ($rows as $r) {
            $icon = $statusIcon[$r['status']] ?? '⚪';
            $text .= "{$icon} لاین{$r['lane_number']} - {$r['queue_position']}: {$r['plate_number']} ({$r['model']})\n";
        }
        tgSendMessage($chatId, $text);
    } catch (Throwable $e) {
        error_log('tgAdminQueue error: ' . $e->getMessage());
        tgSendMessage($chatId, 'خطا در دریافت صف.');
    }
}

// ---------------------------------------------------------------
// Helper: تبدیل تاریخ میلادی به شمسی (با jdf.php)
// ---------------------------------------------------------------

function tgJdate(?string $date): string {
    if (!$date) return '';
    $ts = strtotime($date);
    if (!$ts) return $date;
    if (!function_exists('jdate')) {
        require_once __DIR__ . '/../includes/jdf.php';
    }
    return jdate('Y/m/d', $ts);
}

// ================================================================
// فاز ۲ — اطلاع‌رسانی خودکار وضعیت خودرو به مشتری
// این توابع از داخل visit_controller.php (createVisit / updateVisitStatus)
// فراخوانی می‌شوند. هرگز نباید جریان اصلی را بشکنند (همگی try/catch).
// ================================================================

/**
 * یافتن همه chat_idهای متصل به یک خودرو
 * (ممکن است چند نفر یک ماشین را شریک باشند)
 * @return int[]
 */
function tgFindChatsForCar(int $carId): array {
    if (!isset($GLOBALS['pdo']) || $carId <= 0) return [];
    try {
        $stmt = $GLOBALS['pdo']->prepare(
            'SELECT chat_id FROM telegram_chats WHERE car_id = ? AND is_active = 1'
        );
        $stmt->execute([$carId]);
        $rows = $stmt->fetchAll();
    } catch (Throwable $e) {
        error_log('tgFindChatsForCar error: ' . $e->getMessage());
        return [];
    }
    return array_map('intval', array_column($rows, 'chat_id'));
}

function tgFindChatsForCarOrPhone(int $carId, ?string $phoneNumber = null): array {
    if (!isset($GLOBALS['pdo'])) return [];
    $chatIds = $carId > 0 ? tgFindChatsForCar($carId) : [];
    $variants = tgPhoneLookupVariants((string)$phoneNumber);
    if (!empty($variants)) {
        try {
            $placeholders = implode(',', array_fill(0, count($variants), '?'));
            $stmt = $GLOBALS['pdo']->prepare(
                "SELECT chat_id FROM telegram_chats WHERE is_active = 1 AND phone_number IN ($placeholders)"
            );
            $stmt->execute($variants);
            $chatIds = array_merge($chatIds, array_map('intval', array_column($stmt->fetchAll(), 'chat_id')));
        } catch (Throwable $e) {
            error_log('tgFindChatsForCarOrPhone error: ' . $e->getMessage());
        }
    }
    return array_values(array_unique(array_filter($chatIds)));
}

/**
 * ارسال اطلاع‌رسانی تغییر وضعیت یک بازدید به مشتری از طریق تلگرام.
 *
 * اگر تلگرام غیرفعال باشد، مشتری ربات را متصل نکرده باشد، یا وضعیت تغییر
 * نکرده باشد، بی‌صدا برمی‌گردد. خطای تلگرام هرگز جریان اصلی را نمی‌شکند.
 *
 * @param int         $visitId   شناسه بازدید
 * @param string      $newStatus وضعیت جدید (waiting/in_progress/ready/delivered/canceled)
 * @param string|null $oldStatus وضعیت قبلی (اگر null باشد، همیشه اطلاع می‌دهد)
 */
function tgNotifyVisitStatus(int $visitId, string $newStatus, ?string $oldStatus = null): void {
    // اگر وضعیت واقعاً تغییر نکرده، اطلاع‌رسانی نکن (جلوگیری از پیام تکراری)
    if ($oldStatus !== null && $oldStatus === $newStatus) return;

    // اگر تلگرام غیرفعال است، کاری نکن (SMS همچنان از مسیر خودش ارسال می‌شود)
    if (!isTelegramEnabled()) return;

    try {
        // نیاز به getVisitById از visit_controller
        if (!function_exists('getVisitById')) {
            require_once __DIR__ . '/visit_controller.php';
        }
        $visit = getVisitById($visitId);
        if (!$visit) return;

        $carId = (int)($visit['car_id'] ?? 0);
        if (!$carId) return;

        $chats = tgFindChatsForCarOrPhone($carId, $visit['phone_number'] ?? null);
        if (empty($chats)) {
            error_log('tgNotifyVisitStatus skipped: no active Telegram chat for visit #' . $visitId . ', car #' . $carId);
            return;
        }

        $text = tgBuildStatusMessage($visit, $newStatus);
        foreach ($chats as $chatId) {
            // در صف outbox ثبت می‌شود تا رابط اپراتور با قطعی/کندی تلگرام متوقف نشود.
            // worker یا fallback مرورگر در چرخه بعدی صف را ارسال می‌کند.
            tgQueueOutbox($chatId, $text);
        }
    } catch (Throwable $e) {
        // خطای تلگرام نباید جریان اصلی (ایجاد/تغییر وضعیت بازدید) را بشکند
        error_log('tgNotifyVisitStatus error (visit #' . $visitId . ', ' . $newStatus . '): ' . $e->getMessage());
    }
}

/**
 * ساخت متن پیام اطلاع‌رسانی بر اساس وضعیت جدید بازدید.
 * از قالب‌های قابل ویرایش استفاده می‌کند.
 */
function tgBuildStatusMessage(array $visit, string $status): string {
    $plate   = $visit['plate_number'] ?? '';
    $model   = $visit['model'] ?? '';
    $services= $visit['services_list'] ?? '';
    $total   = (int)($visit['total_cost'] ?? 0);
    $totalFmt= number_format($total) . ' تومان';
    $shop    = tgSetting('shop_name', 'کارواش');

    // متغیرهای مشترک
    $modelLine = $model ? " ({$model})" : '';
    $servicesLine = $services ? '🛠 سرویس: ' . $services . "\n" : '';
    $queueLine = '';
    $etaLine = '';
    if ($status === 'waiting') {
        if (!empty($visit['queue_position']) && !empty($visit['lane_number'])) {
            $queueLine = '🔢 نوبت شما: لاین ' . $visit['lane_number'] . ' - موقع ' . $visit['queue_position'] . "\n";
        }
        if (!empty($visit['estimated_completion_time'])) {
            $etaTime = date('H:i', strtotime($visit['estimated_completion_time']));
            $etaLine = '⏰ زمان تخمینی آماده شدن: ' . $etaTime . "\n";
        }
    }

    $templateKey = 'status_' . $status;
    return tgRenderTemplate($templateKey, [
        'plate'        => $plate,
        'model_line'   => $modelLine,
        'services_line'=> $servicesLine,
        'queue_line'   => $queueLine,
        'eta_line'     => $etaLine,
        'amount'       => $totalFmt,
        'shop_name'    => $shop,
    ]);
}

function tgFindChatsForDiscountTarget(?int $carId = null, ?string $phoneNumber = null): array {
    if (!isset($GLOBALS['pdo'])) return [];
    $chatIds = [];
    if ($carId && $carId > 0) {
        $chatIds = array_merge($chatIds, tgFindChatsForCar($carId));
    }
    $phone = tgNormalizePhone($phoneNumber ?? '');
    if ($phone !== '') {
        try {
            $stmt = $GLOBALS['pdo']->prepare('SELECT chat_id FROM telegram_chats WHERE phone_number = ? AND is_active = 1');
            $stmt->execute([$phone]);
            $chatIds = array_merge($chatIds, array_map('intval', array_column($stmt->fetchAll(), 'chat_id')));
        } catch (Throwable $e) {
            error_log('tgFindChatsForDiscountTarget error: ' . $e->getMessage());
        }
    }
    return array_values(array_unique(array_filter($chatIds)));
}

function tgNotifyDiscountApplied(int $visitId, string $code, int $discountAmount, int $newTotal): void {
    if (!isTelegramEnabled()) return;
    try {
        if (!function_exists('getVisitById')) {
            require_once __DIR__ . '/visit_controller.php';
        }
        $visit = getVisitById($visitId);
        if (!$visit) return;
        $chats = tgFindChatsForCar((int)($visit['car_id'] ?? 0));
        if (empty($chats)) return;
        $text = tgRenderTemplate('discount_applied', [
            'code' => strtoupper(trim($code)),
            'plate' => $visit['plate_number'] ?? '',
            'model_line' => !empty($visit['model']) ? ' (' . $visit['model'] . ')' : '',
            'amount' => number_format($discountAmount) . ' تومان',
            'total' => number_format($newTotal) . ' تومان',
            'shop_name' => tgSetting('shop_name', 'کارواش'),
        ]);
        foreach ($chats as $chatId) {
            tgQueueOutbox($chatId, $text);
        }
    } catch (Throwable $e) {
        error_log('tgNotifyDiscountApplied error: ' . $e->getMessage());
    }
}

function tgSendDiscountToTargets(int $discountId): int {
    if (!isTelegramEnabled()) return 0;
    require_once __DIR__ . '/discount_controller.php';
    $discount = getDiscount($discountId);
    if (!$discount) return 0;
    $targets = getDiscountTargets($discountId);
    if (empty($targets)) return 0;

    $queued = 0;
    $seen = [];
    $text = tgRenderTemplate('discount_assigned', [
        'code' => $discount['code'],
        'value' => formatDiscountValue($discount),
        'validity_line' => buildDiscountValidityLine($discount),
        'shop_name' => tgSetting('shop_name', 'کارواش'),
    ]);
    foreach ($targets as $target) {
        $chats = tgFindChatsForDiscountTarget((int)($target['car_id'] ?? 0), $target['phone_number'] ?? null);
        foreach ($chats as $chatId) {
            if (isset($seen[$chatId])) continue;
            $seen[$chatId] = true;
            if (tgQueueOutbox($chatId, $text)) $queued++;
        }
    }
    return $queued;
}

function tgGetBroadcastRecipients(string $targetType, ?string $targetValue = null): array {
    if (!isset($GLOBALS['pdo'])) return [];
    $targetValue = trim((string)$targetValue);
    try {
        if ($targetType === 'all') {
            $stmt = $GLOBALS['pdo']->query('SELECT chat_id FROM telegram_chats WHERE is_active = 1');
            return array_map('intval', array_column($stmt->fetchAll(), 'chat_id'));
        }
        if ($targetType === 'car') {
            return tgFindChatsForCar((int)$targetValue);
        }
        if ($targetType === 'phone') {
            return tgFindChatsForDiscountTarget(null, $targetValue);
        }
        if ($targetType === 'chat') {
            $chatId = (int)$targetValue;
            return $chatId > 0 ? [$chatId] : [];
        }
    } catch (Throwable $e) {
        error_log('tgGetBroadcastRecipients error: ' . $e->getMessage());
    }
    return [];
}

function tgQueueBroadcastMessage(string $message, string $targetType = 'all', ?string $targetValue = null, ?int $createdBy = null, ?string $title = null): int {
    if (!isTelegramEnabled()) return 0;
    try {
        if (!isset($GLOBALS['pdo']) || !method_exists($GLOBALS['pdo'], 'exec')) {
            return 0;
        }
        $GLOBALS['pdo']->exec("CREATE TABLE IF NOT EXISTS `telegram_broadcasts` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `title` VARCHAR(150) DEFAULT NULL,
            `message` TEXT NOT NULL,
            `target_type` ENUM('all','car','phone','chat') NOT NULL DEFAULT 'all',
            `target_value` VARCHAR(100) DEFAULT NULL,
            `queued_count` INT UNSIGNED NOT NULL DEFAULT 0,
            `created_by` INT UNSIGNED DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (`created_by`) REFERENCES `users`(`user_id`) ON DELETE SET NULL,
            INDEX `idx_tg_broadcasts_created` (`created_at`),
            INDEX `idx_tg_broadcasts_target` (`target_type`, `target_value`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) {
        error_log('tgQueueBroadcastMessage ensure table error: ' . $e->getMessage());
    }
    $recipients = array_values(array_unique(tgGetBroadcastRecipients($targetType, $targetValue)));
    if (empty($recipients)) return 0;
    $text = tgRenderTemplate('broadcast_message', [
        'message' => trim($message),
        'shop_name' => tgSetting('shop_name', 'کارواش'),
    ]);
    $queued = 0;
    foreach ($recipients as $chatId) {
        if (tgQueueOutbox((int)$chatId, $text)) $queued++;
    }
    try {
        $stmt = $GLOBALS['pdo']->prepare('INSERT INTO telegram_broadcasts (title, message, target_type, target_value, queued_count, created_by) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute([$title, $message, $targetType, $targetValue, $queued, $createdBy]);
    } catch (Throwable $e) {
        error_log('tgQueueBroadcastMessage log error: ' . $e->getMessage());
    }
    return $queued;
}

// ================================================================
// فاز ۳ — رزرو نوبت (Booking) با ماشین حالت و Inline Keyboards
// ================================================================

/**
 * دریافت لیست سرویس‌های فعال از دیتابیس
 * @return array [['service_id'=>int,'service_name'=>string,'category'=>string], ...]
 */
function tgGetActiveServices(): array {
    if (!isset($GLOBALS['pdo'])) return [];
    try {
        $stmt = $GLOBALS['pdo']->query('SELECT service_id, service_name, category FROM services WHERE is_active = 1 ORDER BY category, service_name');
        return $stmt ? $stmt->fetchAll() : [];
    } catch (Throwable $e) {
        error_log('tgGetActiveServices error: ' . $e->getMessage());
        return [];
    }
}

/**
 * تعداد نوبت‌های رزرو شده در یک تاریخ و ساعت مشخص
 * @return int
 */
function tgCountAppointmentsAtSlot(string $date, string $time): int {
    if (!isset($GLOBALS['pdo'])) return 0;
    try {
        $stmt = $GLOBALS['pdo']->prepare(
            "SELECT COUNT(*) FROM appointments
             WHERE appointment_date = ? AND appointment_time = ? AND status IN ('pending','confirmed','arrived')"
        );
        $stmt->execute([$date, $time]);
        return (int)$stmt->fetchColumn();
    } catch (Throwable $e) {
        error_log('tgCountAppointmentsAtSlot error: ' . $e->getMessage());
        return 0;
    }
}

/**
 * محاسبه اسلات‌های زمانی در دسترس برای یک تاریخ
 * بر اساس work_start / work_end / slot_minutes و تعداد لاین‌ها (num_lanes)
 * یک اسلات پر است اگر تعداد نوبت‌ها >= num_lanes باشد.
 * @return array [['time'=>'08:00','available'=>bool], ...]
 */
function tgGetAvailableSlots(string $gregorianDate): array {
    $start = tgSetting('work_start', '08:00');
    $end   = tgSetting('work_end', '20:00');
    $slot  = (int)tgSetting('slot_minutes', '30');
    $lanes = (int)tgSetting('num_lanes', '3');
    if ($slot <= 0) $slot = 30;
    if ($lanes <= 0) $lanes = 1;

    $slots = [];
    $curTs = strtotime($gregorianDate . ' ' . $start);
    $endTs = strtotime($gregorianDate . ' ' . $end);
    while ($curTs < $endTs) {
        $timeStr = date('H:i', $curTs);
        $count = tgCountAppointmentsAtSlot($gregorianDate, $timeStr);
        $slots[] = [
            'time'      => $timeStr,
            'available' => $count < $lanes,
            'count'     => $count,
        ];
        $curTs = strtotime("+{$slot} minutes", $curTs);
    }
    return $slots;
}

/**
 * برچسب شمسی یک تاریخ میلادی (مثال: "جمعه ۱۴۰۳/۱۰/۲۵")
 */
function tgJalaliDateLabel(string $gregorianDate): string {
    if (!function_exists('jdate')) {
        require_once __DIR__ . '/../includes/jdf.php';
    }
    $ts = strtotime($gregorianDate);
    if (!$ts) return $gregorianDate;
    // 'l' = نام روز هفته، jdate فارسی برمی‌گرداند
    $dayName = jdate('l', $ts);
    $dateStr = jdate('Y/m/d', $ts);
    return $dayName . ' ' . $dateStr;
}

/**
 * ساخت کیبورد انتخاب سرویس‌ها (multi-select با toggle)
 */
function tgBuildServiceKeyboard(array $selectedIds): array {
    $services = tgGetActiveServices();
    if (empty($services)) {
        // هیچ سرویس فعالی موجود نیست
        return tgInlineKeyboard([[]]);
    }
    $rows = [];
    foreach ($services as $s) {
        $isSelected = in_array((int)$s['service_id'], $selectedIds, true);
        $mark = $isSelected ? ' ✅' : '';
        $rows[] = [[
            'text' => ($s['service_name'] ?? '') . $mark,
            'callback_data' => 'srv:' . $s['service_id'],
        ]];
    }
    // دکمه ادامه
    $rows[] = [['text' => '➡️ ادامه (انتخاب تاریخ)', 'callback_data' => 'srv_done']];
    $rows[] = [['text' => '❌ انصراف', 'callback_data' => 'cancel_booking']];
    return tgInlineKeyboard($rows);
}

/**
 * کیبورد انتخاب تاریخ (N روز آینده)
 */
function tgBuildDateKeyboard(int $leadDays): array {
    $rows = [];
    $today = date('Y-m-d');
    $cols = [];
    for ($i = 0; $i < $leadDays; $i++) {
        $date = date('Y-m-d', strtotime("+{$i} days", strtotime($today)));
        $label = tgJalaliDateLabel($date);
        $cols[] = ['text' => $label, 'callback_data' => 'date:' . $i];
        if (count($cols) === 1) { // هر ردیف یک دکمه (چون متن‌ها طولانی هستند)
            $rows[] = $cols;
            $cols = [];
        }
    }
    if (!empty($cols)) $rows[] = $cols;
    $rows[] = [['text' => '⬅️ بازگشت (انتخاب سرویس)', 'callback_data' => 'book_back_service']];
    $rows[] = [['text' => '❌ انصراف', 'callback_data' => 'cancel_booking']];
    return tgInlineKeyboard($rows);
}

/**
 * کیبورد انتخاب ساعت (اسلات‌های در دسترس)
 */
function tgBuildTimeKeyboard(string $gregorianDate): array {
    $slots = tgGetAvailableSlots($gregorianDate);
    $rows = [];
    $cols = [];
    $added = 0;
    foreach ($slots as $slot) {
        if (!$slot['available']) continue; // اسلات‌های پر را نمایش نده
        $cols[] = ['text' => $slot['time'], 'callback_data' => 'time:' . $slot['time']];
        $added++;
        if (count($cols) === 3) {
            $rows[] = $cols;
            $cols = [];
        }
    }
    if (!empty($cols)) $rows[] = $cols;
    if ($added === 0) {
        $rows[] = [['text' => '📅 همه ظرفیت‌های این روز پر است', 'callback_data' => 'noop']];
    }
    $rows[] = [['text' => '⬅️ بازگشت (انتخاب تاریخ)', 'callback_data' => 'book_back_date']];
    $rows[] = [['text' => '❌ انصراف', 'callback_data' => 'cancel_booking']];
    return tgInlineKeyboard($rows);
}

// ---------------------------------------------------------------
// هندلر /book — شروع جریان رزرو
// ---------------------------------------------------------------

function tgHandleBook(int $chatId, ?array $chat): void {
    // باید احراز هویت و خودرو انتخاب شده باشد
    if (!$chat || empty($chat['car_id'])) {
        tgSendCarRequiredMessage($chatId, $chat);
        return;
    }
    // باید در ساعات کاری باشد
    if (!tgIsWorkHour()) {
        tgSendMessage($chatId, tgClosedMessage());
        return;
    }

    $services = tgGetActiveServices();
    if (empty($services)) {
        tgSendMessage($chatId, "⚠️ در حال حاضر سرویس فعالی برای رزرو وجود ندارد.\n\nبعداً تلاش کنید.", tgMainMenuKeyboard($chat));
        return;
    }

    // شروع ماشین حالت
    tgSetChatState($chatId, TG_STATE_AWAITING_SERVICE, ['service_ids' => [], 'service_names' => []]);
    $text = "📅 رزرو نوبت\n\nلطفاً سرویس(های) مورد نظر را انتخاب کنید (می‌توانید چند سرویس انتخاب کنید):\n\n"
          . "روی هر سرویس بزنید تا انتخاب/لغو انتخاب شود ✅\n"
          . "سپس «➡️ ادامه» را بزنید.";
    tgSendMessage($chatId, $text, tgBuildServiceKeyboard([]));
}

// ---------------------------------------------------------------
// هندلر callback‌های رزرو (در دیسپچر اصلی فراخوانی می‌شوند)
// ---------------------------------------------------------------

/**
 * تلاش برای لغو یک نوبت pending کاربر
 */
function tgHandleCancelBooking(int $chatId, ?array $chat): void {
    if (!$chat || empty($chat['car_id'])) {
        tgSendCarRequiredMessage($chatId, $chat);
        return;
    }
    $carId = (int)$chat['car_id'];
    if (!isset($GLOBALS['pdo'])) return;

    // آخرین نوبت pending این خودرو
    try {
        $stmt = $GLOBALS['pdo']->prepare(
            "SELECT * FROM appointments
             WHERE car_id = ? AND status = 'pending'
             ORDER BY appointment_date DESC, appointment_time DESC LIMIT 1"
        );
        $stmt->execute([$carId]);
        $appt = $stmt->fetch();
    } catch (Throwable $e) {
        error_log('tgHandleCancelBooking fetch error: ' . $e->getMessage());
        $appt = false;
    }

    if (!$appt) {
        tgSendMessage($chatId, "شما نوبت pending‌ای برای لغو ندارید.", tgMainMenuKeyboard($chat));
        return;
    }
    $ok = updateAppointmentStatus((int)$appt['appointment_id'], 'canceled');
    if ($ok) {
        $dateLabel = tgJalaliDateLabel($appt['appointment_date']);
        $time = substr($appt['appointment_time'], 0, 5);
        $text = "✅ نوبت شما لغو شد.\n\n"
              . "📅 تاریخ: {$dateLabel}\n⏰ ساعت: {$time}\n\n"
              . "می‌توانید نوبت جدید را با /book رزرو کنید.";
        tgSendMessage($chatId, $text, tgMainMenuKeyboard($chat));
        // اطلاع به مدیران
        tgNotifyAdminsNewAppointment($appt['appointment_id'], $action = 'cancel');
    } else {
        tgSendMessage($chatId, "خطا در لغو نوبت. دوباره تلاش کنید.", tgMainMenuKeyboard($chat));
    }
}

/**
 * لیست نوبت‌های آینده کاربر
 */
function tgHandleMyBookings(int $chatId, ?array $chat): void {
    if (!$chat || empty($chat['car_id'])) {
        tgSendCarRequiredMessage($chatId, $chat);
        return;
    }
    $carId = (int)$chat['car_id'];
    if (!isset($GLOBALS['pdo'])) return;

    try {
        $today = date('Y-m-d');
        $stmt = $GLOBALS['pdo']->prepare(
            "SELECT * FROM appointments
             WHERE car_id = ? AND appointment_date >= ? AND status IN ('pending','confirmed')
             ORDER BY appointment_date, appointment_time"
        );
        $stmt->execute([$carId, $today]);
        $rows = $stmt->fetchAll();
    } catch (Throwable $e) {
        error_log('tgHandleMyBookings error: ' . $e->getMessage());
        $rows = [];
    }

    if (empty($rows)) {
        tgSendMessage($chatId, "شما نوبت آینده‌ای ندارید.\n\nبرای رزرو نوبت جدید /book را بفرستید.", tgMainMenuKeyboard($chat));
        return;
    }

    // دریافت نام سرویس‌ها (سازگار با همه نسخه‌های MySQL — بدون JSON_CONTAINS)
    $allServices = [];
    if (isset($GLOBALS['pdo'])) {
        try {
            $srvStmt = $GLOBALS['pdo']->query('SELECT service_id, service_name FROM services WHERE is_active = 1');
            foreach (($srvStmt ? $srvStmt->fetchAll() : []) as $s) {
                $allServices[(int)$s['service_id']] = $s['service_name'];
            }
        } catch (Throwable $e) { /* ignore */ }
    }

    $statusMap = ['pending' => '⏳ در انتظار تأیید', 'confirmed' => '✅ تأیید شده', 'arrived' => '🚗 حاضر شده'];
    $text = "📋 نوبت‌های آینده شما:\n\n";
    $i = 1;
    foreach ($rows as $r) {
        $dateLabel = tgJalaliDateLabel($r['appointment_date']);
        $time = substr($r['appointment_time'], 0, 5);
        $st = $statusMap[$r['status']] ?? $r['status'];
        // نام سرویس‌ها از JSON
        $srvNames = [];
        if (!empty($r['service_ids'])) {
            $ids = json_decode($r['service_ids'], true);
            if (is_array($ids)) {
                foreach ($ids as $sid) {
                    $sid = (int)$sid;
                    if (isset($allServices[$sid])) $srvNames[] = $allServices[$sid];
                }
            }
        }
        $srvStr = $srvNames ? implode('، ', $srvNames) : '—';
        $text .= "{$i}. 📅 {$dateLabel} | ⏰ {$time}\n";
        $text .= "   🛠 {$srvStr}\n";
        $text .= "   وضعیت: {$st}\n\n";
        $i++;
    }
    $text .= "برای لغو آخرین نوبت pending، /cancel را بفرستید.";
    tgSendMessage($chatId, $text, tgMainMenuKeyboard($chat));
}

// ---------------------------------------------------------------
// ایجاد نوبت از روی state_data
// ---------------------------------------------------------------

/**
 * از state_data، نوبت می‌سازد. در صورت موفقیت appointment_id برمی‌گرداند.
 */
function tgCreateBooking(int $chatId, array $chat): ?int {
    $carId = (int)($chat['car_id'] ?? 0);
    if (!$carId) return null;

    $stateData = $chat['state_data'] ? json_decode($chat['state_data'], true) : [];
    $serviceIds = $stateData['service_ids'] ?? [];
    $date = $stateData['date'] ?? null;
    $time = $stateData['time'] ?? null;
    if (empty($serviceIds) || !$date || !$time) return null;

    // اطلاعات خودرو برای customer_name و phone
    $car = getCarById($carId);
    $customerName = $car['owner_name'] ?? '';
    $phone = $car['phone_number'] ?? '';

    $apptId = createAppointment([
        'car_id'        => $carId,
        'customer_name' => $customerName,
        'phone'         => $phone,
        'service_ids'   => $serviceIds,
        'appointment_date' => $date,
        'appointment_time'=> $time,
        'lane'          => 1,
        'notes'         => 'رزرو از طریق ربات تلگرام',
    ]);
    return $apptId > 0 ? $apptId : null;
}

// ---------------------------------------------------------------
// اطلاع‌رسانی به مدیر: نوبت جدید/لغو
// ---------------------------------------------------------------

/**
 * اطلاع به همه ادمین‌ها درباره یک نوبت جدید یا لغو.
 * @param int    $appointmentId
 * @param string $action 'new' یا 'cancel'
 */
function tgNotifyAdminsNewAppointment(int $appointmentId, string $action = 'new'): void {
    $appt = getAppointmentById($appointmentId);
    if (!$appt) return;

    $dateLabel = tgJalaliDateLabel($appt['appointment_date']);
    $time = substr($appt['appointment_time'], 0, 5);
    $plate = $appt['plate_number'] ?? '';
    $model = $appt['model'] ?? '';
    $owner = $appt['customer_name'] ?? '';
    $phone = $appt['phone'] ?? '';

    // نام سرویس‌ها (سازگار با همه نسخه‌های MySQL — بدون JSON_CONTAINS)
    $serviceNames = '';
    if (!empty($appt['service_ids'])) {
        $ids = json_decode($appt['service_ids'], true);
        if (is_array($ids) && !empty($ids) && isset($GLOBALS['pdo'])) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            try {
                $stmt = $GLOBALS['pdo']->prepare("SELECT GROUP_CONCAT(service_name SEPARATOR '، ') FROM services WHERE service_id IN ($placeholders)");
                $stmt->execute(array_map('intval', $ids));
                $serviceNames = $stmt->fetchColumn() ?: '';
            } catch (Throwable $e) { /* ignore */ }
        }
    }

    // نوتیفیکیشن درون‌برنامه‌ای پنل ادمین (همیشه — حتی اگر تلگرام غیرفعال باشد)
    if (function_exists('addNotification')) {
        if ($action === 'cancel') {
            notifyCancelledBooking($owner, $plate, $dateLabel, $time);
        } else {
            notifyNewBooking($appointmentId, $owner, $phone, $plate, $dateLabel, $time, $serviceNames);
        }
    }

    // ارسال پیام تلگرام به ادمین‌ها (فقط اگر تلگرام فعال باشد)
    if (!isTelegramEnabled()) return;
    $admins = tgGetActiveAdmins();
    if (empty($admins)) return;

    if ($action === 'cancel') {
        $title = "❌ لغو نوبت";
    } else {
        $title = "📅 نوبت رزرو شده جدید";
    }
    $text = "{$title}\n\n"
          . "👤 مشتری: {$owner}\n"
          . "📞 تلفن: {$phone}\n"
          . "🚗 خودرو: {$plate}" . ($model ? " ({$model})" : "") . "\n"
          . "📅 تاریخ: {$dateLabel}\n"
          . "⏰ ساعت: {$time}\n"
          . "🛠 سرویس: {$serviceNames}\n\n"
          . "وضعیت: " . ($appt['status'] ?? 'pending');

    foreach ($admins as $adminChatId) {
        tgQueueOutbox($adminChatId, $text);
    }
}

/**
 * اطلاع‌رسانی به مشتری درباره تغییر وضعیت نوبت (تأیید/لغو توسط اپراتور).
 *
 * @param int    $appointmentId
 * @param string $newStatus     وضعیت جدید (confirmed یا canceled)
 */
function tgNotifyCustomerAppointmentStatus(int $appointmentId, string $newStatus): void {
    if (!isTelegramEnabled()) return;

    $appt = getAppointmentById($appointmentId);
    if (!$appt) return;

    $carId = (int)($appt['car_id'] ?? 0);
    $phone = $appt['phone'] ?? null;
    if (!$carId && !$phone) return;

    $chats = tgFindChatsForCarOrPhone($carId, $phone);
    if (empty($chats)) return;

    $dateLabel = tgJalaliDateLabel($appt['appointment_date']);
    $time = substr($appt['appointment_time'], 0, 5);
    $plate = $appt['plate_number'] ?? '';

    // نام سرویس‌ها
    $serviceNames = '';
    if (!empty($appt['service_ids'])) {
        $ids = json_decode($appt['service_ids'], true);
        if (is_array($ids) && !empty($ids) && isset($GLOBALS['pdo'])) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            try {
                $stmt = $GLOBALS['pdo']->prepare("SELECT GROUP_CONCAT(service_name SEPARATOR '، ') FROM services WHERE service_id IN ($placeholders)");
                $stmt->execute(array_map('intval', $ids));
                $serviceNames = $stmt->fetchColumn() ?: '';
            } catch (Throwable $e) { /* ignore */ }
        }
    }

    if ($newStatus === 'confirmed') {
        $text = "✅ نوبت شما تأیید شد\n\n"
              . "🚗 خودرو: {$plate}\n"
              . "📅 تاریخ: {$dateLabel}\n"
              . "⏰ ساعت: {$time}\n"
              . "🛠 سرویس: {$serviceNames}\n\n"
              . "لطفاً در زمان مقرر مراجعه کنید.";
    } elseif ($newStatus === 'canceled') {
        $text = "❌ نوبت شما لغو شد\n\n"
              . "🚗 خودرو: {$plate}\n"
              . "📅 تاریخ: {$dateLabel}\n"
              . "⏰ ساعت: {$time}\n\n"
              . "برای رزرو نوبت جدید /book را بفرستید.";
    } else {
        return;
    }

    foreach ($chats as $chatId) {
        tgQueueOutbox($chatId, $text);
    }
}

// ---------------------------------------------------------------
// دیسپچر callback‌های رزرو
// (از tgHandleCallbackQuery فراخوانی می‌شود)
// ---------------------------------------------------------------

function tgHandleBookCallback(int $chatId, int $messageId, string $data, ?array $chat): void {
    $state = $chat['state'] ?? TG_STATE_IDLE;
    $stateData = $chat['state_data'] ? json_decode($chat['state_data'], true) : [];
    if (!is_array($stateData)) $stateData = [];

    // --- انتخاب/لغو انتخاب سرویس ---
    if (str_starts_with($data, 'srv:')) {
        $serviceId = (int)substr($data, 4);
        $ids = $stateData['service_ids'] ?? [];
        $names = $stateData['service_names'] ?? [];
        $key = array_search($serviceId, $ids, true);
        if ($key === false) {
            $ids[] = $serviceId;
            // نام سرویس را پیدا کن
            $services = tgGetActiveServices();
            foreach ($services as $s) {
                if ((int)$s['service_id'] === $serviceId) {
                    $names[] = $s['service_name'];
                    break;
                }
            }
        } else {
            array_splice($ids, $key, 1);
            array_splice($names, $key, 1);
        }
        $stateData['service_ids'] = array_values($ids);
        $stateData['service_names'] = array_values($names);
        tgSetChatState($chatId, TG_STATE_AWAITING_SERVICE, $stateData);
        // آپدیت کیبورد (ویرایش پیام فعلی)
        tgEditMessageKeyboard($chatId, $messageId, tgBuildServiceKeyboard($ids),
            "📅 رزرو نوبت\n\nلطفاً سرویس(های) مورد نظر را انتخاب کنید:\n\nانتخاب شده: " . (empty($ids) ? 'هیچ' : implode('، ', $names)));
        return;
    }

    // --- ادامه از سرویس به تاریخ ---
    if ($data === 'srv_done') {
        $ids = $stateData['service_ids'] ?? [];
        if (empty($ids)) {
            tgAnswerCallback('');
            tgSendMessage($chatId, "⚠️ حداقل یک سرویس انتخاب کنید.");
            return;
        }
        $leadDays = (int)tgSetting('booking_lead_days', '7');
        if ($leadDays <= 0) $leadDays = 7;
        tgSetChatState($chatId, TG_STATE_AWAITING_DATE, $stateData);
        $text = "📅 انتخاب تاریخ\n\nلطفاً تاریخ مراجعه را انتخاب کنید:";
        tgEditMessageKeyboard($chatId, $messageId, tgBuildDateKeyboard($leadDays), $text);
        return;
    }

    // --- انتخاب تاریخ ---
    if (str_starts_with($data, 'date:')) {
        $offset = (int)substr($data, 5);
        $today = date('Y-m-d');
        $date = date('Y-m-d', strtotime("+{$offset} days", strtotime($today)));
        $stateData['date'] = $date;
        $stateData['date_label'] = tgJalaliDateLabel($date);
        tgSetChatState($chatId, TG_STATE_AWAITING_TIME, $stateData);
        $text = "⏰ انتخاب ساعت\n\nتاریخ انتخاب شده: " . $stateData['date_label'] . "\n\nساعت‌های در دسترس:";
        tgEditMessageKeyboard($chatId, $messageId, tgBuildTimeKeyboard($date), $text);
        return;
    }

    // --- انتخاب ساعت ---
    if (str_starts_with($data, 'time:')) {
        $time = substr($data, 5, 5);
        $stateData['time'] = $time;
        tgSetChatState($chatId, TG_STATE_AWAITING_CONFIRM, $stateData);
        // ساخت پیام تأیید
        $ids = $stateData['service_ids'] ?? [];
        $names = $stateData['service_names'] ?? [];
        $dateLabel = $stateData['date_label'] ?? '';
        $text = "✅ تأیید نوبت\n\n"
              . "🛠 سرویس: " . implode('، ', $names) . "\n"
              . "📅 تاریخ: {$dateLabel}\n"
              . "⏰ ساعت: {$time}\n\n"
              . "آیا تأیید می‌کنید؟";
        $kb = tgInlineKeyboard([
            [['text' => '✅ تأیید و رزرو', 'callback_data' => 'confirm_booking'],
             ['text' => '❌ انصراف', 'callback_data' => 'cancel_booking']],
        ]);
        tgEditMessageKeyboard($chatId, $messageId, $kb, $text);
        return;
    }

    // --- تأیید نهایی ---
    if ($data === 'confirm_booking') {
        $apptId = tgCreateBooking($chatId, $chat);
        if ($apptId !== null) {
            $stateData = $chat['state_data'] ? json_decode($chat['state_data'], true) : [];
            $names = $stateData['service_names'] ?? [];
            $dateLabel = $stateData['date_label'] ?? '';
            $time = $stateData['time'] ?? '';
            tgSetChatState($chatId, TG_STATE_IDLE);
            $text = tgRenderTemplate('booking_confirmed', [
                'services' => implode('، ', $names),
                'date'     => $dateLabel,
                'time'     => $time,
            ]);
            tgEditMessageKeyboard($chatId, $messageId, tgInlineKeyboard([]), $text);
            // منوی اصلی
            $updated = tgGetChat($chatId);
            if ($updated) tgSendMessage($chatId, tgMainMenuText($updated), tgMainMenuKeyboard($updated));
            // اطلاع به مدیران
            tgNotifyAdminsNewAppointment($apptId, 'new');
        } else {
            tgSendMessage($chatId, "⚠️ خطا در ثبت نوبت. لطفاً دوباره /book را بفرستید.", tgMainMenuKeyboard($chat));
            tgSetChatState($chatId, TG_STATE_IDLE);
        }
        return;
    }

    // --- انصراف ---
    if ($data === 'cancel_booking') {
        tgSetChatState($chatId, TG_STATE_IDLE);
        tgEditMessageKeyboard($chatId, $messageId, tgInlineKeyboard([]), "❌ رزرو لغو شد.");
        $updated = tgGetChat($chatId);
        if ($updated) tgSendMessage($chatId, tgMainMenuText($updated), tgMainMenuKeyboard($updated));
        return;
    }

    // --- بازگشت به انتخاب سرویس ---
    if ($data === 'book_back_service') {
        tgSetChatState($chatId, TG_STATE_AWAITING_SERVICE, $stateData);
        $ids = $stateData['service_ids'] ?? [];
        $names = $stateData['service_names'] ?? [];
        tgEditMessageKeyboard($chatId, $messageId, tgBuildServiceKeyboard($ids),
            "📅 رزرو نوبت\n\nلطفاً سرویس(های) مورد نظر را انتخاب کنید:\n\nانتخاب شده: " . (empty($ids) ? 'هیچ' : implode('، ', $names)));
        return;
    }

    // --- بازگشت به انتخاب تاریخ ---
    if ($data === 'book_back_date') {
        $leadDays = (int)tgSetting('booking_lead_days', '7');
        if ($leadDays <= 0) $leadDays = 7;
        tgSetChatState($chatId, TG_STATE_AWAITING_DATE, $stateData);
        tgEditMessageKeyboard($chatId, $messageId, tgBuildDateKeyboard($leadDays), "📅 انتخاب تاریخ\n\nلطفاً تاریخ مراجعه را انتخاب کنید:");
        return;
    }

    if ($data === 'noop') {
        // بدون عمل (مثلاً پیام "ظرفیت پر است")
        return;
    }
}

/**
 * ویرایش متن/کیبورد پیام فعلی (به‌جای ارسال پیام جدید، برای روان‌تر بودن).
 * اگر نشد، یک پیام جدید می‌فرستد.
 */
function tgEditMessageKeyboard(int $chatId, int $messageId, array $keyboard, string $text): void {
    $ok = tgEditMessageText($chatId, $messageId, $text, $keyboard);
    if (!$ok) {
        // fallback: ارسال پیام جدید
        tgSendMessage($chatId, $text, $keyboard);
    }
}

// ================================================================
// فاز ۴ — اطلاع‌رسانی به مدیر (پرداخت / شیفت / خلاصه روزانه)
// ================================================================

/**
 * اطلاع به مدیران از یک پرداخت جدید.
 * @param int    $visitId شناسه بازدید
 * @param int    $amount  مبلغ پرداخت (تومان)
 * @param string $method روش پرداخت (cash/POS/wallet/C2C)
 */
function tgNotifyAdminsPayment(int $visitId, int $amount, string $method): void {
    if (!isTelegramEnabled()) return;
    $admins = tgGetActiveAdmins();
    if (empty($admins)) return;

    $methodMap = ['cash' => '💵 نقدی', 'POS' => '💳 پوز', 'wallet' => '👛 کیف پول', 'C2C' => '🔄 کارت‌به‌کارت'];
    $methodLabel = $methodMap[$method] ?? $method;

    // اطلاعات بازدید
    $visit = null;
    if (function_exists('getVisitById')) {
        $visit = getVisitById($visitId);
    }
    $plate  = $visit['plate_number'] ?? '—';
    $model  = $visit['model'] ?? '';
    $owner  = $visit['owner_name'] ?? '—';
    $total  = (int)($visit['total_cost'] ?? 0);
    $paid   = (int)($visit['paid_amount'] ?? 0);
    $pstatus = $visit['payment_status'] ?? '';

    $psMap = ['unpaid' => '❌ پرداخت‌نشده', 'partial' => '🟡 جزیی', 'paid' => '✅ تسویه کامل'];
    $psLabel = $psMap[$pstatus] ?? $pstatus;

    $text = "💰 پرداخت جدید ثبت شد\n\n"
          . "🚗 خودرو: {$plate}" . ($model ? " ({$model})" : "") . "\n"
          . "👤 مشتری: {$owner}\n"
          . "💵 مبلغ پرداخت: " . number_format($amount) . " تومان ({$methodLabel})\n"
          . "💰 مبلغ کل فاکتور: " . number_format($total) . " تومان\n"
          . "✅ جمع پرداخت‌شده: " . number_format($paid) . " تومان\n"
          . "📊 وضعیت پرداخت: {$psLabel}";

    foreach ($admins as $chatId) {
        tgQueueOutbox($chatId, $text);
    }
}

/**
 * اطلاع به مدیران از بسته شدن یک شیفت.
 */
function tgNotifyAdminsShiftClosed(int $shiftId, int $closingCash, int $expected, int $difference): void {
    if (!isTelegramEnabled()) return;
    $admins = tgGetActiveAdmins();
    if (empty($admins)) return;

    $diffLabel = $difference === 0 ? '✅ مطابقت دارد' : ($difference > 0 ? '🔺 مازاد' : '🔻 کسری');
    $diffStr = ($difference > 0 ? '+' : '') . number_format($difference);

    $text = "🔧 شیفت بسته شد\n\n"
          . "شماره شیفت: #{$shiftId}\n"
          . "💵 صندوق شمارش‌شده: " . number_format($closingCash) . " تومان\n"
          . "📊 صندوق مورد انتظار: " . number_format($expected) . " تومان\n"
          . "{$diffLabel}: {$diffStr} تومان";

    foreach ($admins as $chatId) {
        tgQueueOutbox($chatId, $text);
    }
}

// ---------------------------------------------------------------
// خلاصه روزانه خودکار
// ---------------------------------------------------------------

/**
 * ارسال خلاصه روزانه به همه ادمین‌ها.
 * در صورت ارسال موفق، کلید telegram_daily_stats_sent را به تاریخ امروز تنظیم می‌کند.
 * @return bool
 */
function tgSendDailySummary(): bool {
    if (!isTelegramEnabled()) return false;
    $admins = tgGetActiveAdmins();
    if (empty($admins)) return false;

    $today = date('Y-m-d');
    $dateLabel = tgJdate($today);

    // جمع‌آوری آمار با getDailyIncome (از settlement_controller)
    $income = [];
    if (function_exists('getDailyIncome')) {
        try {
            $income = getDailyIncome($today);
        } catch (Throwable $e) {
            error_log('tgSendDailySummary getDailyIncome error: ' . $e->getMessage());
        }
    }

    $totalIncome = (int)($income['total_income'] ?? 0);
    $cashIncome  = (int)($income['cash_income'] ?? 0);
    $posIncome   = (int)($income['pos_income'] ?? 0);
    $walletIncome= (int)($income['wallet_income'] ?? 0);
    $c2cIncome   = (int)($income['c2c_income'] ?? 0);
    $totalVisits = (int)($income['total_visits'] ?? 0);
    $paidVisits  = (int)($income['paid_visits'] ?? 0);
    $unpaidVisits= (int)($income['unpaid_visits'] ?? 0);

    // آمار صف امروز
    $inQueue = 0; $ready = 0; $delivered = 0; $canceled = 0;
    if (isset($GLOBALS['pdo'])) {
        try {
            $stmt = $GLOBALS['pdo']->prepare(
                "SELECT status, COUNT(*) AS c FROM car_visits WHERE DATE(visit_date) = ?
                 GROUP BY status"
            );
            $stmt->execute([$today]);
            foreach ($stmt->fetchAll() as $r) {
                switch ($r['status']) {
                    case 'waiting':
                    case 'in_progress': $inQueue += (int)$r['c']; break;
                    case 'ready':       $ready = (int)$r['c']; break;
                    case 'delivered':   $delivered = (int)$r['c']; break;
                    case 'canceled':     $canceled = (int)$r['c']; break;
                }
            }
        } catch (Throwable $e) { /* ignore */ }
    }

    // تعداد نوبت‌های رزرو شده امروز (از ربات یا کل)
    $appointmentsToday = 0;
    if (isset($GLOBALS['pdo'])) {
        try {
            $stmt = $GLOBALS['pdo']->prepare(
                "SELECT COUNT(*) FROM appointments WHERE appointment_date = ? AND status IN ('pending','confirmed','arrived')"
            );
            $stmt->execute([$today]);
            $appointmentsToday = (int)$stmt->fetchColumn();
        } catch (Throwable $e) { /* ignore */ }
    }

    $shop = tgSetting('shop_name', 'کارواش');
    $text = "📊 خلاصه روزانه - {$dateLabel}\n"
          . "👤 {$shop}\n\n"
          . "─────────────\n"
          . "🚗 بازدیدهای امروز: {$totalVisits}\n"
          . "   ✅ تسویه‌شده: {$paidVisits}\n"
          . "   ❌ پرداخت‌نشده: {$unpaidVisits}\n"
          . "─────────────\n"
          . "📊 وضعیت بازدیدها:\n"
          . "   🟡 در صف/در حال انجام: {$inQueue}\n"
          . "   ✅ آماده تحویل: {$ready}\n"
          . "   ✅ تحویل شده: {$delivered}\n"
          . "   ❌ لغو شده: {$canceled}\n"
          . "─────────────\n"
          . "📅 نوبت‌های امروز: {$appointmentsToday}\n"
          . "─────────────\n"
          . "💰 درآمد امروز: " . number_format($totalIncome) . " تومان\n"
          . "   💵 نقدی: " . number_format($cashIncome) . "\n"
          . "   💳 پوز: " . number_format($posIncome) . "\n"
          . "   👛 کیف پول: " . number_format($walletIncome) . "\n"
          . "   🔄 کارت‌به‌کارت: " . number_format($c2cIncome) . "\n";

    $sent = false;
    foreach ($admins as $chatId) {
        // ارسال مستقیم (نه در صف) چون این پیام مهم است
        $mid = tgSendMessage($chatId, $text);
        if ($mid !== null) {
            $sent = true;
            tgLogMessage($chatId, 'out', $text);
        }
    }

    if ($sent) {
        // ثبت تاریخ ارسال برای جلوگیری از ارسال مجدد امروز
        tgSaveSetting('telegram_daily_stats_sent', $today);
    }
    return $sent;
}

/**
 * بررسی آیا خلاصه روزانه امروز ارسال شده؟
 */
function tgIsDailySummarySent(): bool {
    $sent = tgSetting('telegram_daily_stats_sent', '');
    return $sent === date('Y-m-d');
}

/**
 * بررسی آیا زمان ارسال خلاصه روزانه رسیده؟
 * وقتی زمان فعلی >= work_end باشد.
 */
function tgIsDailySummaryTime(): bool {
    $workEnd = tgSetting('work_end', '20:00');
    return date('H:i') >= $workEnd;
}

// ---------------------------------------------------------------
// دستورات ادمین (گسترش یافته)
// ---------------------------------------------------------------

/**
 * گزارش درآمد امروز (یا بازه) به ادمین
 */
function tgAdminRevenue(int $chatId): void {
    if (!isset($GLOBALS['pdo'])) return;
    try {
        $today = date('Y-m-d');
        $income = getDailyIncome($today);
        $text = "💰 درآمد امروز (" . tgJdate($today) . ")\n\n"
              . "💵 کل درآمد: " . number_format((int)$income['total_income']) . " تومان\n"
              . "   نقدی: " . number_format((int)$income['cash_income']) . "\n"
              . "   پوز: " . number_format((int)$income['pos_income']) . "\n"
              . "   کیف پول: " . number_format((int)$income['wallet_income']) . "\n"
              . "   کارت‌به‌کارت: " . number_format((int)$income['c2c_income']) . "\n\n"
              . "🚗 بازدید: " . $income['total_visits'] . " (تسویه‌شده: " . $income['paid_visits'] . ")";
        tgSendMessage($chatId, $text);
    } catch (Throwable $e) {
        error_log('tgAdminRevenue error: ' . $e->getMessage());
        tgSendMessage($chatId, 'خطا در دریافت درآمد.');
    }
}

/**
 * لیست بازدیدهای امروز به ادمین
 */
function tgAdminToday(int $chatId): void {
    if (!isset($GLOBALS['pdo'])) return;
    try {
        $today = date('Y-m-d');
        $stmt = $GLOBALS['pdo']->prepare(
            "SELECT v.*, c.plate_number, c.model, c.owner_name,
                    (SELECT GROUP_CONCAT(service_name SEPARATOR '، ') FROM visit_services vs JOIN services s ON vs.service_id=s.service_id WHERE vs.visit_id=v.visit_id) AS services_list
             FROM car_visits v
             LEFT JOIN cars c ON v.car_id = c.car_id
             WHERE DATE(v.visit_date) = ?
             ORDER BY v.visit_id DESC LIMIT 15"
        );
        $stmt->execute([$today]);
        $rows = $stmt->fetchAll();
        if (empty($rows)) {
            tgSendMessage($chatId, 'هیچ بازدیدی امروز ثبت نشده است.');
            return;
        }
        $statusIcon = ['waiting'=>'🟡','in_progress'=>'🔵','ready'=>'✅','delivered'=>'✅','canceled'=>'❌'];
        $payIcon = ['unpaid'=>'❌','partial'=>'🟡','paid'=>'✅'];
        $text = "📋 آخرین بازدیدهای امروز (" . tgJdate($today) . "):\n\n";
        $i = 1;
        foreach ($rows as $r) {
            $icon = $statusIcon[$r['status']] ?? '⚪';
            $picon = $payIcon[$r['payment_status']] ?? '⚪';
            $text .= "{$i}. {$icon} {$r['plate_number']} ({$r['model']}) {$picon}\n";
            $text .= "   مبلغ: " . number_format((int)$r['total_cost']) . " | " . ($r['services_list'] ?: '—') . "\n";
            $i++;
        }
        tgSendMessage($chatId, $text);
    } catch (Throwable $e) {
        error_log('tgAdminToday error: ' . $e->getMessage());
        tgSendMessage($chatId, 'خطا در دریافت بازدیدها.');
    }
}

/**
 * لیست ادمین‌های تلگرام
 */
function tgAdminListAdmins(int $chatId): void {
    if (!isset($GLOBALS['pdo'])) return;
    try {
        $stmt = $GLOBALS['pdo']->query('SELECT chat_id, username, added_at, is_active FROM telegram_admins ORDER BY added_at');
        $rows = $stmt ? $stmt->fetchAll() : [];
        if (empty($rows)) {
            tgSendMessage($chatId, 'هیچ ادمینی ثبت نشده است.');
            return;
        }
        $text = "👥 ادمین‌های ربات:\n\n";
        $i = 1;
        foreach ($rows as $r) {
            $active = (int)$r['is_active'] === 1 ? '✅' : '❌';
            $uname = $r['username'] ? '@' . $r['username'] : '—';
            $text .= "{$i}. {$active} {$uname}\n   chat_id: `{$r['chat_id']}`\n";
            $i++;
        }
        $text .= "\nبرای افزودن: /addadmin CHAT_ID\nبرای حذف: /deladmin CHAT_ID";
        tgSendMessage($chatId, $text, null, 'Markdown');
    } catch (Throwable $e) {
        error_log('tgAdminListAdmins error: ' . $e->getMessage());
        tgSendMessage($chatId, 'خطا در دریافت لیست ادمین‌ها.');
    }
}

/**
 * افزودن ادمین با chat_id
 */
function tgAdminAddAdmin(int $chatId, int $targetChatId): void {
    // اطلاعات کاربر را از telegram_chats بگیر (اگر ثبت شده)
    $username = null;
    if (isset($GLOBALS['pdo'])) {
        try {
            $stmt = $GLOBALS['pdo']->prepare('SELECT username FROM telegram_chats WHERE chat_id = ?');
            $stmt->execute([$targetChatId]);
            $username = $stmt->fetchColumn() ?: null;
        } catch (Throwable $e) { /* ignore */ }
    }
    $ok = tgAddAdmin($targetChatId, null, $username);
    if ($ok) {
        tgSendMessage($chatId, "✅ ادمین با chat_id `{$targetChatId}` اضافه شد.", null, 'Markdown');
        // به ادمین جدید هم اطلاع بده
        $uname = $username ? '@' . $username : '';
        tgSendMessage($targetChatId, "🎉 شما به‌عنوان ادمین ربات کارواش اضافه شدید!\n\nدستورات ادمین:\n/stats - آمار\n/queue - صف\n/today - بازدیدهای امروز\n/revenue - درآمد\n/admins - لیست ادمین‌ها");
    } else {
        tgSendMessage($chatId, "⚠️ خطا در افزودن ادمین.");
    }
}

/**
 * حذف (غیرفعال کردن) ادمین
 */
function tgAdminDelAdmin(int $chatId, int $targetChatId): void {
    if (!isset($GLOBALS['pdo'])) return;
    try {
        $stmt = $GLOBALS['pdo']->prepare('UPDATE telegram_admins SET is_active = 0 WHERE chat_id = ?');
        $stmt->execute([$targetChatId]);
        if ($stmt->rowCount() > 0) {
            tgSendMessage($chatId, "✅ ادمین با chat_id `{$targetChatId}` غیرفعال شد.", null, 'Markdown');
        } else {
            tgSendMessage($chatId, "⚠️ این chat_id در لیست ادمین‌ها نبود.");
        }
    } catch (Throwable $e) {
        tgSendMessage($chatId, "⚠️ خطا در حذف ادمین.");
    }
}

/**
 * منوی ادمین (نمایش وقتی ادمین /start یا /admin می‌زند)
 */
function tgAdminMenu(int $chatId): void {
    $text = "🔧 پنل ادمین ربات کارواش\n\n"
          . "دستورات ادمین:\n\n"
          . "📊 /stats — آمار امروز (خلاصه)\n"
          . "📋 /today — بازدیدهای امروز\n"
          . "🟡 /queue — صف فعلی\n"
          . "💰 /revenue — درآمد امروز\n"
          . "👥 /admins — لیست ادمین‌ها\n"
          . "➕ /addadmin CHAT_ID — افزودن ادمین\n"
          . "➖ /deladmin CHAT_ID — حذف ادمین\n";
    tgSendMessage($chatId, $text);
}

// ================================================================
// فاز ۵ — مدیریت کاربران ربات (بک‌اند)
// ================================================================

/**
 * مسدود/فعال کردن یک کاربر ربات.
 */
function tgToggleChatActive(int $chatId, bool $active): bool {
    if (!isset($GLOBALS['pdo'])) return false;
    try {
        $stmt = $GLOBALS['pdo']->prepare('UPDATE telegram_chats SET is_active = ? WHERE chat_id = ?');
        return $stmt->execute([$active ? 1 : 0, $chatId]);
    } catch (Throwable $e) {
        error_log('tgToggleChatActive error: ' . $e->getMessage());
        return false;
    }
}

/**
 * ریست state یک کاربر به idle + پاک‌سازی state_data.
 */
function tgResetChatState(int $chatId): bool {
    if (!isset($GLOBALS['pdo'])) return false;
    try {
        $stmt = $GLOBALS['pdo']->prepare('UPDATE telegram_chats SET state = "idle", state_data = NULL WHERE chat_id = ?');
        return $stmt->execute([$chatId]);
    } catch (Throwable $e) {
        error_log('tgResetChatState error: ' . $e->getMessage());
        return false;
    }
}

/**
 * حذف یک کاربر از جدول telegram_chats (برای پاک‌سازی داده‌های ربات قبلی).
 */
function tgDeleteChat(int $chatId): bool {
    if (!isset($GLOBALS['pdo'])) return false;
    try {
        $GLOBALS['pdo']->prepare('DELETE FROM telegram_admins WHERE chat_id = ?')->execute([$chatId]);
        $stmt = $GLOBALS['pdo']->prepare('DELETE FROM telegram_chats WHERE chat_id = ?');
        return $stmt->execute([$chatId]);
    } catch (Throwable $e) {
        error_log('tgDeleteChat error: ' . $e->getMessage());
        return false;
    }
}

/**
 * حذف تمام کاربران از جدول telegram_chats (برای ریست کامل هنگام تغییر ربات).
 */
function tgDeleteAllChats(): bool {
    if (!isset($GLOBALS['pdo'])) return false;
    try {
        $GLOBALS['pdo']->exec('DELETE FROM telegram_admins');
        $GLOBALS['pdo']->exec('DELETE FROM telegram_chats');
        $GLOBALS['pdo']->exec('DELETE FROM telegram_messages');
        $GLOBALS['pdo']->exec('DELETE FROM telegram_outbox');
        $GLOBALS['pdo']->exec('UPDATE telegram_update_offset SET last_offset = 0 WHERE id = 1');
        return true;
    } catch (Throwable $e) {
        error_log('tgDeleteAllChats error: ' . $e->getMessage());
        return false;
    }
}

/**
 * آمار کاربران ربات.
 * @return array ['total'=>int, 'active'=>int, 'verified'=>int, 'blocked'=>int]
 */
function tgGetChatStats(): array {
    if (!isset($GLOBALS['pdo'])) return ['total'=>0,'active'=>0,'verified'=>0,'blocked'=>0];
    try {
        $total = (int)$GLOBALS['pdo']->query('SELECT COUNT(*) FROM telegram_chats')->fetchColumn();
        $active = (int)$GLOBALS['pdo']->query('SELECT COUNT(*) FROM telegram_chats WHERE is_active = 1')->fetchColumn();
        $verified = (int)$GLOBALS['pdo']->query('SELECT COUNT(*) FROM telegram_chats WHERE phone_number IS NOT NULL AND phone_number <> ""')->fetchColumn();
        $blocked = (int)$GLOBALS['pdo']->query('SELECT COUNT(*) FROM telegram_chats WHERE is_active = 0')->fetchColumn();
    } catch (Throwable $e) {
        return ['total'=>0,'active'=>0,'verified'=>0,'blocked'=>0];
    }
    return ['total'=>$total, 'active'=>$active, 'verified'=>$verified, 'blocked'=>$blocked];
}

/**
 * لیست صفحه‌بندی شده کاربران ربات (با جستجو).
 * @return array ['rows'=>array, 'total'=>int]
 */
function tgGetAllChats(int $page = 1, int $perPage = 20, string $search = ''): array {
    if (!isset($GLOBALS['pdo'])) return ['rows'=>[], 'total'=>0];
    $page = max(1, $page);
    $offset = ($page - 1) * $perPage;
    $where = '';
    $params = [];
    if ($search !== '') {
        $where = 'WHERE tc.phone_number LIKE ? OR tc.first_name LIKE ? OR tc.username LIKE ? OR CAST(tc.chat_id AS CHAR) LIKE ?';
        $like = '%' . $search . '%';
        $params = [$like, $like, $like, $like];
    }
    try {
        $countStmt = $GLOBALS['pdo']->prepare("SELECT COUNT(*) FROM telegram_chats tc {$where}");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $sql = "SELECT tc.*, c.plate_number, c.model AS car_model
                FROM telegram_chats tc
                LEFT JOIN cars c ON tc.car_id = c.car_id
                {$where}
                ORDER BY tc.updated_at DESC
                LIMIT ? OFFSET ?";
        $stmt = $GLOBALS['pdo']->prepare($sql);
        $i = 1;
        foreach ($params as $p) { $stmt->bindValue($i++, $p); }
        $stmt->bindValue($i++, $perPage, PDO::PARAM_INT);
        $stmt->bindValue($i, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
    } catch (Throwable $e) {
        error_log('tgGetAllChats error: ' . $e->getMessage());
        return ['rows'=>[], 'total'=>0];
    }
    return ['rows'=>$rows, 'total'=>$total];
}

/**
 * لیست همه ادمین‌ها با اطلاعات کامل (برای پنل).
 */
function tgGetAllAdmins(): array {
    if (!isset($GLOBALS['pdo'])) return [];
    try {
        return $GLOBALS['pdo']->query('SELECT * FROM telegram_admins ORDER BY added_at DESC')->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * فعال/غیرفعال کردن ادمین.
 */
function tgSetAdminActive(int $chatId, bool $active): bool {
    if (!isset($GLOBALS['pdo'])) return false;
    try {
        $stmt = $GLOBALS['pdo']->prepare('UPDATE telegram_admins SET is_active = ? WHERE chat_id = ?');
        return $stmt->execute([$active ? 1 : 0, $chatId]);
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * حذف کامل یک ادمین.
 */
function tgDeleteAdmin(int $chatId): bool {
    if (!isset($GLOBALS['pdo'])) return false;
    try {
        $stmt = $GLOBALS['pdo']->prepare('DELETE FROM telegram_admins WHERE chat_id = ?');
        return $stmt->execute([$chatId]);
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * تعداد پیام‌های امروز (ورودی/خروجی).
 */
function tgGetMessageStats(): array {
    if (!isset($GLOBALS['pdo'])) return ['in_today'=>0, 'out_today'=>0, 'outbox_pending'=>0];
    try {
        $today = date('Y-m-d');
        $inToday = (int)$GLOBALS['pdo']->prepare('SELECT COUNT(*) FROM telegram_messages WHERE direction = "in" AND DATE(created_at) = ?')->execute([$today]) ? 0 : 0;
        $stmt = $GLOBALS['pdo']->prepare('SELECT COUNT(*) FROM telegram_messages WHERE direction = "in" AND DATE(created_at) = ?');
        $stmt->execute([$today]);
        $inToday = (int)$stmt->fetchColumn();
        $stmt = $GLOBALS['pdo']->prepare('SELECT COUNT(*) FROM telegram_messages WHERE direction = "out" AND DATE(created_at) = ?');
        $stmt->execute([$today]);
        $outToday = (int)$stmt->fetchColumn();
        $outboxPending = (int)$GLOBALS['pdo']->query('SELECT COUNT(*) FROM telegram_outbox WHERE sent_at IS NULL')->fetchColumn();
    } catch (Throwable $e) {
        return ['in_today'=>0, 'out_today'=>0, 'outbox_pending'=>0];
    }
    return ['in_today'=>$inToday, 'out_today'=>$outToday, 'outbox_pending'=>$outboxPending];
}

/**
 * آخرین پیام‌ها (برای لاگ در پنل).
 */
function tgGetRecentMessages(int $limit = 50, ?int $chatId = null, ?string $direction = null): array {
    if (!isset($GLOBALS['pdo'])) return [];
    try {
        $sql = 'SELECT * FROM telegram_messages WHERE 1=1';
        $params = [];
        if ($chatId !== null) { $sql .= ' AND chat_id = ?'; $params[] = $chatId; }
        if ($direction !== null) { $sql .= ' AND direction = ?'; $params[] = $direction; }
        $sql .= ' ORDER BY created_at DESC LIMIT ?';
        $stmt = $GLOBALS['pdo']->prepare($sql);
        $i = 1;
        foreach ($params as $p) { $stmt->bindValue($i++, $p); }
        $stmt->bindValue($i, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

// ================================================================
// فاز ۵ — کیبورد ادمین جدا
// ================================================================

/**
 * کیبورد اختصاصی ادمین
 */
function tgAdminKeyboard(): array {
    $rows = [
        [['text' => '📊 آمار', 'callback_data' => 'admin_stats'],
         ['text' => '📋 امروز', 'callback_data' => 'admin_today']],
        [['text' => '🟡 صف', 'callback_data' => 'admin_queue'],
         ['text' => '💰 درآمد', 'callback_data' => 'admin_revenue']],
        [['text' => '👥 ادمین‌ها', 'callback_data' => 'admin_admins'],
         ['text' => '🔧 پنل', 'callback_data' => 'admin_menu']],
        [['text' => '👤 حالت مشتری', 'callback_data' => 'switch_customer_mode']],
    ];
    return tgInlineKeyboard($rows);
}

/**
 * متن خوش‌آمدگویی ادمین
 */
function tgAdminWelcomeText(): string {
    $name = tgSetting('shop_name', 'کارواش');
    return "🔧 پنل ادمین {$name}\n\nشما در حالت ادمین هستید.\n\nاز منوی زیر انتخاب کنید یا دستورات زیر را بفرستید:\n\n"
         . "📊 /stats — آمار امروز\n"
         . "📋 /today — بازدیدهای امروز\n"
         . "🟡 /queue — صف فعلی\n"
         . "💰 /revenue — درآمد امروز\n"
         . "👥 /admins — لیست ادمین‌ها\n"
         . "➕ /addadmin CHAT_ID\n"
         . "➖ /deladmin CHAT_ID\n\n"
         . "برای تست قابلیت‌های مشتری، دکمه «👤 حالت مشتری» را بزنید.";
}
