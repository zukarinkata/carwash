<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAdmin();
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/telegram.php';
require_once __DIR__ . '/../../includes/telegram_runner.php';
require_once __DIR__ . '/../../controllers/bot_controller.php';

$page_title = 'ربات تلگرام';
$adminPage = 'telegram.php';

$message = '';
$error = '';

function adminSaveTelegramSettingsFromPost(): bool {
    global $pdo;

    $telegramKeys = [
        'telegram_bot_token', 'telegram_bot_username', 'telegram_api_base_url', 'telegram_proxy', 'telegram_php_cli_path', 'bot_help_url',
    ];
    $operationKeys = ['work_start', 'work_end', 'slot_minutes', 'booking_lead_days'];
    try {
        $saved = true;
        foreach ($telegramKeys as $k) {
            if ($k === 'telegram_proxy') {
                continue;
            }
            if (array_key_exists($k, $_POST)) {
                $saved = tgSaveSetting($k, trim((string)$_POST[$k])) && $saved;
            }
        }
        if (array_key_exists('telegram_proxy', $_POST)) {
            $proxy = trim((string)$_POST['telegram_proxy']);
            $stmtProxy = $pdo->prepare('INSERT INTO settings (setting_key, setting_value, setting_group, description)
                                        VALUES ("telegram_proxy", ?, "telegram", "پروکسی تلگرام")
                                        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), setting_group = VALUES(setting_group)');
            $saved = $stmtProxy->execute([$proxy]) && $saved;
        }

        $stmt = $pdo->prepare('INSERT INTO settings (setting_key, setting_value, setting_group) VALUES (?, ?, "operations")
                               ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        foreach ($operationKeys as $k) {
            if (array_key_exists($k, $_POST)) {
                $saved = $stmt->execute([$k, trim((string)$_POST[$k])]) && $saved;
            }
        }
        $saved = tgSaveSetting('telegram_enabled', isset($_POST['telegram_enabled']) ? '1' : '0') && $saved;

        return $saved;
    } catch (Throwable $e) {
        error_log('Telegram settings save error: ' . $e->getMessage());
        return false;
    }
}

function adminTelegramProxyValue(): string {
    global $pdo;
    try {
        $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
        $stmt->execute(['telegram_proxy']);
        $value = $stmt->fetchColumn();
        return $value === false || $value === null ? '' : (string)$value;
    } catch (Throwable $e) {
        error_log('Telegram proxy read error: ' . $e->getMessage());
        return '';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_settings') {
        if (adminSaveTelegramSettingsFromPost()) {
            header('Location: telegram.php?saved=1');
            exit;
        }
        $error = 'ذخیره تنظیمات ناموفق بود. اتصال پایگاه داده را بررسی کنید.';
    } elseif ($action === 'add_admin') {
        $chatId = (int)($_POST['chat_id'] ?? 0);
        if ($chatId > 0) {
            $username = null;
            try {
                $stmt = $pdo->prepare('SELECT username FROM telegram_chats WHERE chat_id = ?');
                $stmt->execute([$chatId]);
                $username = $stmt->fetchColumn() ?: null;
            } catch (Throwable $e) {}
            if (tgAddAdmin($chatId, null, $username)) {
                $message = "ادمین با chat_id {$chatId} اضافه شد.";
            } else {
                $error = 'خطا در افزودن ادمین.';
            }
        } else {
            $error = 'chat_id نامعتبر است.';
        }
    } elseif ($action === 'toggle_admin') {
        $chatId = (int)($_POST['chat_id'] ?? 0);
        $active = ($_POST['active'] ?? '0') === '1';
        tgSetAdminActive($chatId, $active);
        $message = $active ? 'ادمین فعال شد.' : 'ادمین غیرفعال شد.';
    } elseif ($action === 'delete_admin') {
        $chatId = (int)($_POST['chat_id'] ?? 0);
        tgDeleteAdmin($chatId);
        $message = 'ادمین حذف شد.';
    } elseif ($action === 'toggle_user') {
        $chatId = (int)($_POST['chat_id'] ?? 0);
        $active = ($_POST['active'] ?? '0') === '1';
        tgToggleChatActive($chatId, $active);
        $message = $active ? 'کاربر فعال شد.' : 'کاربر مسدود شد.';
    } elseif ($action === 'reset_user_state') {
        $chatId = (int)($_POST['chat_id'] ?? 0);
        tgResetChatState($chatId);
        $message = 'وضعیت کاربر ریست شد.';
    } elseif ($action === 'delete_user') {
        $chatId = (int)($_POST['chat_id'] ?? 0);
        if ($chatId > 0 && tgDeleteChat($chatId)) {
            $message = 'کاربر با موفقیت حذف شد.';
        } else {
            $error = 'خطا در حذف کاربر.';
        }
    } elseif ($action === 'delete_all_users') {
        if (tgDeleteAllChats()) {
            $message = 'تمام کاربران، ادمین‌ها، پیام‌ها و صف ارسال پاک شدند.';
        } else {
            $error = 'خطا در پاک‌سازی کامل.';
        }
    } elseif ($action === 'save_template') {
        $key = $_POST['template_key'] ?? '';
        $title = $_POST['title'] ?? '';
        $body = $_POST['body'] ?? '';
        if ($key && $title && $body) {
            if (tgSaveTemplate($key, $title, $body)) {
                $message = "قالب «{$title}» ذخیره شد.";
            } else {
                $error = 'خطا در ذخیره قالب.';
            }
        } else {
            $error = 'همه فیلدهای قالب الزامی است.';
        }
    } elseif ($action === 'reset_template') {
        $key = $_POST['template_key'] ?? '';
        if (tgResetTemplate($key)) {
            $message = 'قالب به مقدار پیش‌فرض بازگردانده شد.';
        } else {
            $error = 'خطا در بازگردانی قالب.';
        }
    } elseif ($action === 'send_broadcast') {
        $text = trim($_POST['broadcast_message'] ?? '');
        $targetType = $_POST['target_type'] ?? 'all';
        $targetValue = trim($_POST['target_value'] ?? '');
        $title = trim($_POST['broadcast_title'] ?? '');
        if ($text === '') {
            $error = 'متن پیام الزامی است.';
        } elseif (!in_array($targetType, ['all','car','phone','chat'], true)) {
            $error = 'نوع مخاطب نامعتبر است.';
        } elseif ($targetType !== 'all' && $targetValue === '') {
            $error = 'برای این نوع مخاطب، مقدار هدف الزامی است.';
        } else {
            $queued = tgQueueBroadcastMessage($text, $targetType, $targetValue ?: null, $_SESSION['user_id'] ?? null, $title ?: null);
            $message = $queued > 0 ? "{$queued} پیام در صف ارسال قرار گرفت." : 'مخاطب تلگرام فعالی یافت نشد یا ربات غیرفعال است.';
        }
    }
}

// ── output starts here: header.php sends HTTP headers + renders <head> ──
if (isset($_GET['saved'])) {
    $message = 'تنظیمات ربات ذخیره شد.';
}

require_once __DIR__ . '/../../includes/header.php';

// مهاجرت خودکار: افزودن تنظیمات BotGate در صورت عدم وجود در دیتابیس
$botgateDefaults = [
    ['telegram_botgate_enabled', '0', 'telegram', 'استفاده از BotGate.ru برای ارسال پیام (دور زدن فیلترینگ)'],
    ['telegram_botgate_bot_id', '', 'telegram', 'شناسه بات در BotGate (مثال: bot_8Kx91aPqZ2)'],
    ['telegram_botgate_api_key', '', 'telegram', 'کلید API BotGate (شروع با bg_live_)'],
];
try {
    $stmtMig = $pdo->prepare('INSERT IGNORE INTO settings (setting_key, setting_value, setting_group, description) VALUES (?, ?, ?, ?)');
    foreach ($botgateDefaults as $row) {
        $stmtMig->execute($row);
    }
} catch (Throwable $e) {
    error_log('BotGate migration error: ' . $e->getMessage());
}

$allSettings = getAllSettings();
$tg = $allSettings['telegram'] ?? [];
$telegramProxy = adminTelegramProxyValue();
$ops = $allSettings['operations'] ?? [];

$chatStats = tgGetChatStats();
$msgStats = tgGetMessageStats();
$admins = tgGetAllAdmins();
$runnerStatus = tgRunnerStatus();

// صفحه‌بندی کاربران
$userPage = max(1, (int)($_GET['user_page'] ?? 1));
$userSearch = trim($_GET['user_search'] ?? '');
$chatsData = tgGetAllChats($userPage, 15, $userSearch);
$chats = $chatsData['rows'];
$totalChats = $chatsData['total'];
$totalUserPages = (int)ceil($totalChats / 15);

// صفحه‌بندی لاگ پیام‌ها
$logPage = max(1, (int)($_GET['log_page'] ?? 1));
$messages = tgGetRecentMessages(50);

// قالب‌ها
$defaultTemplates = tgDefaultTemplates();
$templateTitles = [
    'welcome' => 'خوش‌آمدگویی', 'status_waiting' => 'ثبت در صف',
    'status_in_progress' => 'شروع شستشو', 'status_ready' => 'آماده تحویل',
    'status_delivered' => 'تحویل داده شد', 'status_canceled' => 'لغو بازدید',
    'closed' => 'تعطیلی', 'booking_confirmed' => 'تأیید نوبت',
    'discount_assigned' => 'ارسال کد تخفیف', 'discount_applied' => 'اعمال کد تخفیف',
    'broadcast_message' => 'پیام اطلاع‌رسانی',
];
$templateVars = [
    'welcome' => '{{shop_name}}',
    'status_waiting' => '{{plate}}, {{model_line}}, {{services_line}}, {{queue_line}}, {{eta_line}}, {{amount}}, {{shop_name}}',
    'status_in_progress' => '{{plate}}, {{model_line}}, {{services_line}}, {{shop_name}}',
    'status_ready' => '{{plate}}, {{model_line}}, {{services_line}}, {{amount}}, {{shop_name}}',
    'status_delivered' => '{{plate}}, {{model_line}}, {{services_line}}',
    'status_canceled' => '{{plate}}, {{model_line}}, {{services_line}}',
    'closed' => '{{shop_name}}, {{work_start}}, {{work_end}}',
    'booking_confirmed' => '{{services}}, {{date}}, {{time}}',
    'discount_assigned' => '{{code}}, {{value}}, {{validity_line}}, {{shop_name}}',
    'discount_applied' => '{{code}}, {{plate}}, {{model_line}}, {{amount}}, {{total}}, {{shop_name}}',
    'broadcast_message' => '{{message}}, {{shop_name}}',
];
$storedTemplates = [];
if (isset($pdo)) {
    try {
        $storedTemplates = $pdo->query('SELECT * FROM telegram_templates ORDER BY template_key')->fetchAll();
    } catch (Throwable $e) {}
}
$storedMap = [];
foreach ($storedTemplates as $t) { $storedMap[$t['template_key']] = $t; }

$offsetRow = ['last_offset' => 0];
if (isset($pdo)) {
    try { $offsetRow = $pdo->query('SELECT last_offset FROM telegram_update_offset WHERE id = 1')->fetch() ?: ['last_offset'=>0]; } catch (Throwable $e) {}
}
?>

<div class="page-header">
    <h2>🤖 ربات تلگرام</h2>
</div>

<?php if ($message): ?><div class="alert success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="tabs" style="display:flex;gap:8px;margin-bottom:1rem;flex-wrap:wrap;">
    <button class="tab-btn active" data-tab="tab-settings">⚙️ تنظیمات</button>
    <button class="tab-btn" data-tab="tab-admins">👥 ادمین‌ها</button>
    <button class="tab-btn" data-tab="tab-users">👤 کاربران</button>
    <button class="tab-btn" data-tab="tab-stats">📊 آمار</button>
    <button class="tab-btn" data-tab="tab-log">📋 لاگ پیام‌ها</button>
    <button class="tab-btn" data-tab="tab-templates">📝 قالب‌ها</button>
    <button class="tab-btn" data-tab="tab-broadcast">📣 ارسال پیام</button>
</div>

<!-- تب تنظیمات -->
<div id="tab-settings" class="tab-content active">
    <div class="box">
        <h3>⚙️ تنظیمات ربات تلگرام</h3>
        <form method="post">
            <input type="hidden" name="action" value="save_settings">
            <div class="form-row">
                <div class="form-col">
                    <label>
                        <input type="checkbox" name="telegram_enabled" value="1" <?= ($tg['telegram_enabled']['setting_value'] ?? '0') === '1' ? 'checked' : '' ?>>
                        فعال‌سازی ربات تلگرام
                    </label>
                </div>
            </div>
            <div class="form-row">
                <div class="form-col">
                    <label>توکن ربات (از BotFather):</label>
                    <input type="password" name="telegram_bot_token" value="<?= htmlspecialchars($tg['telegram_bot_token']['setting_value'] ?? '') ?>" placeholder="123456:ABC-DEF..." autocomplete="new-password">
                </div>
                <div class="form-col">
                    <label>یوزرنیم ربات (بدون @):</label>
                    <input type="text" name="telegram_bot_username" value="<?= htmlspecialchars($tg['telegram_bot_username']['setting_value'] ?? '') ?>" placeholder="mycarwash_bot">
                </div>
            </div>
            <div class="form-row">
                <div class="form-col" style="grid-column:span 2;">
                    <label>آدرس پایه Bot API:</label>
                    <input type="text" name="telegram_api_base_url" value="<?= htmlspecialchars($tg['telegram_api_base_url']['setting_value'] ?? 'https://api.telegram.org/bot') ?>" placeholder="https://api.telegram.org/bot">
                    <small style="color:var(--gray-500);">برای حالت عادی همین مقدار پیش‌فرض کافی است. برای سرویس واسط/bridge محلی، مثلاً <code>http://127.0.0.1:8081/bot</code> وارد کنید.</small>
                </div>
            </div>
            <div class="form-row">
                <div class="form-col" style="grid-column:span 2;">
                    <label>پروکسی (اختیاری):</label>
                    <input type="text" name="telegram_proxy" value="<?= htmlspecialchars($telegramProxy) ?>" placeholder="socks5://127.0.0.1:1080 — خالی = بدون پروکسی">
                    <small style="color:var(--gray-500);">
                        اگر VPN روی سیستم/گوشی روشن است این فیلد را <strong>خالی</strong> بگذارید؛ cURL خودکار از مسیر VPN استفاده می‌کند.
                        فقط اگر VPN از نوع TUN نیست و صرفاً یک پروکسی محلی دارید، آدرس آن را وارد کنید (<code>socks5://127.0.0.1:1080</code> یا <code>http://127.0.0.1:8080</code>).
                        لینک‌های MTProto مثل <code>tg://proxy</code> با cURL کار نمی‌کنند.
                    </small>
                </div>
            </div>
            <div style="background:#fff7ed;border:1px solid #fed7aa;border-radius:10px;padding:1rem;margin-top:1rem;">
                <h4 style="margin-top:0;">🔗 ارسال از طریق BotGate (بدون نیاز به VPN)</h4>
                <div class="form-row">
                    <div class="form-col">
                        <label>
                            <input type="checkbox" id="bg_enabled" value="1" <?= ($tg['telegram_botgate_enabled']['setting_value'] ?? '0') === '1' ? 'checked' : '' ?>>
                            فعال‌سازی ارسال از طریق BotGate.ru
                        </label>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-col">
                        <label>شناسه بات (Bot ID):</label>
                        <input type="text" id="bg_bot_id" value="<?= htmlspecialchars($tg['telegram_botgate_bot_id']['setting_value'] ?? '') ?>" placeholder="bot_8Kx91aPqZ2">
                        <small style="color:var(--gray-500);">از پنل BotGate دریافت می‌شود</small>
                    </div>
                    <div class="form-col">
                        <label>کلید API:</label>
                        <input type="password" id="bg_api_key" value="<?= htmlspecialchars($tg['telegram_botgate_api_key']['setting_value'] ?? '') ?>" placeholder="bg_live_xxxxxxxxxxxx" autocomplete="new-password">
                        <small style="color:var(--gray-500);">از پنل BotGate دریافت می‌شود</small>
                    </div>
                </div>
                <div style="display:flex;gap:1rem;align-items:center;margin-top:0.5rem;">
                    <button type="button" class="btn-primary" onclick="saveBotGate()">💾 ذخیره تنظیمات BotGate</button>
                    <span id="bg-result" style="font-weight:600;"></span>
                </div>
                <small style="color:#fbbf24;display:block;margin-top:0.5rem;">
                    ⚠️ با فعال‌سازی این گزینه، ارسال پیام‌های وضعیت خودرو و یادآوری بدون VPN انجام می‌شود. دریافت پیام مشتری (رزرو و...) همچنان نیاز به VPN دارد.
                </small>
            </div>
            <div class="form-row">
                <div class="form-col" style="grid-column:span 2;">
                    <label>مسیر PHP CLI برای اجرای خودکار (اختیاری):</label>
                    <input type="text" name="telegram_php_cli_path" value="<?= htmlspecialchars($tg['telegram_php_cli_path']['setting_value'] ?? '') ?>" placeholder="C:\xampp\php\php.exe">
                    <small style="color:var(--gray-500);">اگر خالی باشد، سامانه مسیرهای رایج XAMPP/KSWeb را خودکار امتحان می‌کند. مسیر تشخیص‌داده‌شده فعلی: <code><?= htmlspecialchars($runnerStatus['php_binary'] ?? 'نامشخص') ?></code></small>
                </div>
            </div>
            <div style="background:var(--gray-50);border:1px solid var(--border);border-radius:10px;padding:1rem;margin-top:1rem;">
                <div style="display:flex;align-items:center;gap:0.8rem;flex-wrap:wrap;">
                    <strong>اجرای خودکار ربات (worker پس‌زمینه):</strong>
                    <span id="worker-state" style="font-weight:700;color:<?= $runnerStatus['running'] ? '#16a34a' : '#d97706' ?>;">
                        <?= $runnerStatus['running'] ? 'در حال اجرا' : 'متوقف — fallback مرورگر فعال است' ?>
                    </span>
                    <button type="button" class="btn-sm btn-primary" onclick="startTelegramWorkerNow(this)">▶️ شروع worker</button>
                    <span id="worker-result" style="font-weight:600;"></span>
                </div>
                <div style="color:var(--gray-500);font-size:0.9rem;margin-top:0.5rem;">
                    پشتیبانی اجرای پس‌زمینه: <?= $runnerStatus['supported'] ? 'بله' : 'خیر (تابع popen غیرفعال است)' ?>
                    <?php if (!empty($runnerStatus['updated_at'])): ?> | آخرین heartbeat: <?= htmlspecialchars($runnerStatus['updated_at']) ?><?php endif; ?>
                    <?php if (!empty($runnerStatus['last_message'])): ?> | وضعیت: <code><?= htmlspecialchars($runnerStatus['last_message']) ?></code><?php endif; ?>
                    <?php if (!empty($runnerStatus['last_error'])): ?> | خطا: <code style="color:#b91c1c;"><?= htmlspecialchars($runnerStatus['last_error']) ?></code><?php endif; ?>
                </div>
                <small style="color:var(--gray-500);display:block;margin-top:0.5rem;">
                    worker یک پروسه دائمی است که پیام‌های تلگرام را می‌گیرد و صف ارسال را خالی می‌کند. با باز شدن هر صفحه سامانه خودکار بررسی و در صورت نیاز اجرا می‌شود؛
                    برای اجرای مستقل از مرورگر، در ویندوز <code>windows\install_task.bat</code> و در اندروید <code>android/install_ksweb_autostart.sh</code> را اجرا کنید.
                </small>
            </div>
            <h4 style="margin-top:1.5rem;">ساعات کاری و رزرو</h4>
            <div class="form-row">
                <div class="form-col">
                    <label>ساعت شروع کار:</label>
                    <input type="time" name="work_start" value="<?= htmlspecialchars($ops['work_start']['setting_value'] ?? '08:00') ?>">
                </div>
                <div class="form-col">
                    <label>ساعت پایان کار:</label>
                    <input type="time" name="work_end" value="<?= htmlspecialchars($ops['work_end']['setting_value'] ?? '20:00') ?>">
                </div>
                <div class="form-col">
                    <label>مدت هر نوبت (دقیقه):</label>
                    <input type="number" name="slot_minutes" value="<?= htmlspecialchars($ops['slot_minutes']['setting_value'] ?? '30') ?>" min="10" max="120">
                </div>
                <div class="form-col">
                    <label>تعداد روزهای قابل رزرو:</label>
                    <input type="number" name="booking_lead_days" value="<?= htmlspecialchars($ops['booking_lead_days']['setting_value'] ?? '7') ?>" min="1" max="30">
                </div>
            </div>
            <div class="form-row">
                <div class="form-col" style="grid-column:span 2;">
                    <label>آدرس صفحه راهنمای مشتری (اختیاری):</label>
                    <input type="text" name="bot_help_url" value="<?= htmlspecialchars($tg['bot_help_url']['setting_value'] ?? '') ?>" placeholder="<?= BASE_URL ?>/bot_help.php">
                </div>
            </div>
            <div style="display:flex;gap:1rem;align-items:center;margin-top:1rem;">
                <button type="submit" name="action" value="save_settings" class="btn-primary">ذخیره تنظیمات</button>
                <button type="button" class="btn-success" onclick="testConnection()">🔌 تست اتصال</button>
                <span id="test-result" style="font-weight:600;"></span>
            </div>
        </form>
    </div>
</div>

<!-- تب ارسال پیام -->
<div id="tab-broadcast" class="tab-content">
    <div class="box">
        <h3>📣 ارسال پیام اطلاع‌رسانی</h3>
        <p style="color:var(--gray-500);font-size:0.9rem;">پیام‌ها در صف تلگرام قرار می‌گیرند و توسط poller ارسال می‌شوند.</p>
        <form method="post">
            <input type="hidden" name="action" value="send_broadcast">
            <div class="form-row">
                <div class="form-col">
                    <label>عنوان داخلی (اختیاری):</label>
                    <input type="text" name="broadcast_title" placeholder="مثلاً تغییر ساعت کاری">
                </div>
                <div class="form-col">
                    <label>مخاطب:</label>
                    <select name="target_type" id="broadcastTargetType" onchange="updateBroadcastTargetHelp()">
                        <option value="all">همه کاربران فعال ربات</option>
                        <option value="car">خودروی خاص (car_id)</option>
                        <option value="phone">شماره موبایل خاص</option>
                        <option value="chat">chat_id خاص</option>
                    </select>
                </div>
            </div>
            <div class="form-row">
                <div class="form-col" style="grid-column:span 2;">
                    <label>مقدار هدف:</label>
                    <input type="text" name="target_value" id="broadcastTargetValue" placeholder="برای ارسال عمومی خالی بماند">
                    <small id="broadcastTargetHelp" style="color:var(--gray-500);">برای ارسال عمومی نیازی به مقدار هدف نیست.</small>
                </div>
            </div>
            <div class="form-row">
                <div class="form-col" style="grid-column:span 2;">
                    <label>متن پیام:</label>
                    <textarea name="broadcast_message" rows="7" required placeholder="متن اطلاع‌رسانی را وارد کنید..." style="width:100%;"></textarea>
                </div>
            </div>
            <button type="submit" class="btn-primary" onclick="return confirm('پیام در صف ارسال تلگرام قرار بگیرد؟')">ارسال پیام</button>
        </form>
    </div>
</div>

<!-- تب ادمین‌ها -->
<div id="tab-admins" class="tab-content">
    <div class="box">
        <h3>👥 مدیریت ادمین‌ها</h3>
        <form method="post" style="margin-bottom:1.5rem;">
            <input type="hidden" name="action" value="add_admin">
            <div class="form-row">
                <div class="form-col">
                    <label>افزودن ادمین با chat_id:</label>
                    <input type="number" name="chat_id" placeholder="مثلاً 123456789" required>
                </div>
                <div class="form-col" style="display:flex;align-items:flex-end;">
                    <button type="submit" class="btn-primary">➕ افزودن</button>
                </div>
            </div>
        </form>
        <table class="table">
            <thead>
                <tr><th>chat_id</th><th>یوزرنیم</th><th>وضعیت</th><th>تاریخ افزودن</th><th>عملیات</th></tr>
            </thead>
            <tbody>
            <?php foreach ($admins as $a): ?>
                <tr>
                    <td><?= htmlspecialchars($a['chat_id']) ?></td>
                    <td><?= $a['username'] ? '@' . htmlspecialchars($a['username']) : '—' ?></td>
                    <td><?= (int)$a['is_active'] === 1 ? '✅ فعال' : '❌ غیرفعال' ?></td>
                    <td><?= htmlspecialchars($a['added_at'] ?? '') ?></td>
                    <td>
                        <form method="post" style="display:inline;">
                            <input type="hidden" name="action" value="toggle_admin">
                            <input type="hidden" name="chat_id" value="<?= (int)$a['chat_id'] ?>">
                            <input type="hidden" name="active" value="<?= (int)$a['is_active'] === 1 ? '0' : '1' ?>">
                            <button type="submit" class="btn-sm <?= (int)$a['is_active'] === 1 ? 'btn-warning' : 'btn-success' ?>">
                                <?= (int)$a['is_active'] === 1 ? 'غیرفعال' : 'فعال' ?>
                            </button>
                        </form>
                        <form method="post" style="display:inline;" onsubmit="return confirm('حذف شود؟')">
                            <input type="hidden" name="action" value="delete_admin">
                            <input type="hidden" name="chat_id" value="<?= (int)$a['chat_id'] ?>">
                            <button type="submit" class="btn-sm btn-danger">🗑 حذف</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($admins)): ?>
                <tr><td colspan="5" style="text-align:center;color:var(--gray-500);">هیچ ادمینی ثبت نشده است.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- تب کاربران -->
<div id="tab-users" class="tab-content">
    <div class="box">
        <h3>👤 کاربران ربات</h3>
        <form method="get" style="margin-bottom:1rem;">
            <input type="hidden" name="user_page" value="1">
            <div class="form-row">
                <div class="form-col" style="grid-column:span 3;">
                    <input type="text" name="user_search" value="<?= htmlspecialchars($userSearch) ?>" placeholder="جستجو با شماره موبایل / نام / chat_id" style="width:100%;">
                </div>
                <div class="form-col">
                    <button type="submit" class="btn-primary">🔍 جستجو</button>
                </div>
            </div>
            <input type="hidden" name="tab" value="users">
        </form>
        <?php if ($totalChats > 0): ?>
        <div style="margin-bottom:1rem;padding:0.75rem;background:var(--danger-light);border:1px solid rgba(248,113,113,.35);border-radius:8px;">
            <form method="post" style="display:inline;" onsubmit="return confirm('⚠️ تمام کاربران، ادمین‌ها، پیام‌ها و صف ارسال پاک خواهند شد. آیا مطمئنید؟')">
                <input type="hidden" name="action" value="delete_all_users">
                <button type="submit" class="btn-sm btn-danger">🗑 حذف تمام کاربران (ریست کامل)</button>
            </form>
            <small style="color:#f87171;margin-right:0.5rem;">هنگام تغییر ربات، این گزینه داده‌های ربات قبلی را پاک می‌کند.</small>
        </div>
        <?php endif; ?>
        <table class="table">
            <thead>
                <tr><th>chat_id</th><th>نام</th><th>موبایل</th><th>خودرو</th><th>وضعیت</th><th>state</th><th>عملیات</th></tr>
            </thead>
            <tbody>
            <?php foreach ($chats as $c): ?>
                <tr>
                    <td><?= htmlspecialchars($c['chat_id']) ?></td>
                    <td><?= htmlspecialchars($c['first_name'] ?? '—') ?></td>
                    <td><?= htmlspecialchars($c['phone_number'] ?? '—') ?></td>
                    <td><?= $c['plate_number'] ? htmlspecialchars($c['plate_number']) : '—' ?></td>
                    <td><?= (int)$c['is_active'] === 1 ? '✅' : '⛔' ?></td>
                    <td><code><?= htmlspecialchars($c['state'] ?? 'idle') ?></code></td>
                    <td>
                        <form method="post" style="display:inline;">
                            <input type="hidden" name="action" value="toggle_user">
                            <input type="hidden" name="chat_id" value="<?= (int)$c['chat_id'] ?>">
                            <input type="hidden" name="active" value="<?= (int)$c['is_active'] === 1 ? '0' : '1' ?>">
                            <button type="submit" class="btn-sm <?= (int)$c['is_active'] === 1 ? 'btn-warning' : 'btn-success' ?>">
                                <?= (int)$c['is_active'] === 1 ? 'مسدود' : 'فعال' ?>
                            </button>
                        </form>
                        <form method="post" style="display:inline;">
                            <input type="hidden" name="action" value="reset_user_state">
                            <input type="hidden" name="chat_id" value="<?= (int)$c['chat_id'] ?>">
                            <button type="submit" class="btn-sm">🔄 ریست</button>
                        </form>
                        <form method="post" style="display:inline;" onsubmit="return confirm('آیا از حذف این کاربر مطمئنید؟')">
                            <input type="hidden" name="action" value="delete_user">
                            <input type="hidden" name="chat_id" value="<?= (int)$c['chat_id'] ?>">
                            <button type="submit" class="btn-sm btn-danger">🗑 حذف</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($chats)): ?>
                <tr><td colspan="7" style="text-align:center;color:var(--gray-500);">هیچ کاربری ثبت نشده است.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
        <?php if ($totalUserPages > 1): ?>
            <div style="margin-top:1rem;text-align:center;">
                <?php for ($p = 1; $p <= $totalUserPages; $p++): ?>
                    <a href="?tab=users&user_page=<?= $p ?>&user_search=<?= urlencode($userSearch) ?>" class="btn-sm <?= $p === $userPage ? 'btn-primary' : '' ?>"><?= $p ?></a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- تب آمار -->
<div id="tab-stats" class="tab-content">
    <div class="box">
        <h3>📊 آمار ربات</h3>
        <div class="form-row">
            <div class="form-col">
                <div style="background:var(--gray-50);padding:1.5rem;border-radius:12px;text-align:center;">
                    <div style="font-size:2rem;font-weight:700;color:var(--primary);"><?= $chatStats['total'] ?></div>
                    <div style="color:var(--gray-500);">کل کاربران</div>
                </div>
            </div>
            <div class="form-col">
                <div style="background:var(--gray-50);padding:1.5rem;border-radius:12px;text-align:center;">
                    <div style="font-size:2rem;font-weight:700;color:#16a34a;"><?= $chatStats['active'] ?></div>
                    <div style="color:var(--gray-500);">فعال</div>
                </div>
            </div>
            <div class="form-col">
                <div style="background:var(--gray-50);padding:1.5rem;border-radius:12px;text-align:center;">
                    <div style="font-size:2rem;font-weight:700;color:#0891b2;"><?= $chatStats['verified'] ?></div>
                    <div style="color:var(--gray-500);">احراز هویت شده</div>
                </div>
            </div>
            <div class="form-col">
                <div style="background:var(--gray-50);padding:1.5rem;border-radius:12px;text-align:center;">
                    <div style="font-size:2rem;font-weight:700;color:#dc2626;"><?= $chatStats['blocked'] ?></div>
                    <div style="color:var(--gray-500);">مسدود</div>
                </div>
            </div>
        </div>
        <h4 style="margin-top:2rem;">پیام‌ها</h4>
        <div class="form-row">
            <div class="form-col">
                <div style="background:rgba(59,130,246,.08);padding:1rem;border-radius:8px;text-align:center;">
                    <div style="font-size:1.5rem;font-weight:700;">📥 <?= $msgStats['in_today'] ?></div>
                    <div style="color:var(--gray-500);">پیام ورودی امروز</div>
                </div>
            </div>
            <div class="form-col">
                <div style="background:var(--success-light);padding:1rem;border-radius:8px;text-align:center;">
                    <div style="font-size:1.5rem;font-weight:700;">📤 <?= $msgStats['out_today'] ?></div>
                    <div style="color:var(--gray-500);">پیام خروجی امروز</div>
                </div>
            </div>
            <div class="form-col">
                <div style="background:var(--warning-light);padding:1rem;border-radius:8px;text-align:center;">
                    <div style="font-size:1.5rem;font-weight:700;">⏳ <?= $msgStats['outbox_pending'] ?></div>
                    <div style="color:var(--gray-500);">در صف ارسال</div>
                </div>
            </div>
            <div class="form-col">
                <div style="background:#f5f3ff;padding:1rem;border-radius:8px;text-align:center;">
                    <div style="font-size:1.5rem;font-weight:700;">🔢 <?= (int)$offsetRow['last_offset'] ?></div>
                    <div style="color:var(--gray-500);">آفست آخرین آپدیت</div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- تب لاگ پیام‌ها -->
<div id="tab-log" class="tab-content">
    <div class="box">
        <h3>📋 آخرین پیام‌ها</h3>
        <div style="max-height:500px;overflow-y:auto;">
        <table class="table">
            <thead>
                <tr><th>زمان</th><th>chat_id</th><th>جهت</th><th>متن</th></tr>
            </thead>
            <tbody>
            <?php foreach ($messages as $m): ?>
                <tr>
                    <td style="white-space:nowrap;"><?= htmlspecialchars($m['created_at'] ?? '') ?></td>
                    <td><?= htmlspecialchars($m['chat_id']) ?></td>
                    <td><?= $m['direction'] === 'in' ? '📥 ورودی' : '📤 خروجی' ?></td>
                    <td style="max-width:400px;word-break:break-word;"><?= htmlspecialchars(mb_substr($m['text'] ?? '', 0, 200)) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($messages)): ?>
                <tr><td colspan="4" style="text-align:center;color:var(--gray-500);">هیچ پیامی ثبت نشده است.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>

<!-- تب قالب‌ها -->
<div id="tab-templates" class="tab-content">
    <div class="box">
        <h3>📝 قالب‌های پیام (قابل ویرایش)</h3>
        <p style="color:var(--gray-500);font-size:0.9rem;margin-bottom:1rem;">متن پیام‌های ربات را اینجا می‌توانید ویرایش کنید. متغیرها به شکل <code>{{name}}</code> استفاده می‌شوند.</p>
        <?php foreach ($templateTitles as $key => $title):
            $currentBody = isset($storedMap[$key]) ? str_replace(['\n','\t'], ["\n","\t"], $storedMap[$key]['body']) : str_replace(['\n','\t'], ["\n","\t"], $defaultTemplates[$key]);
        ?>
        <details style="margin-bottom:0.5rem;border:1px solid var(--gray-200);border-radius:8px;padding:0.5rem 1rem;">
            <summary style="cursor:pointer;font-weight:600;"><?= htmlspecialchars($title) ?> <code style="color:var(--gray-400);font-size:0.8rem;"><?= $key ?></code></summary>
            <form method="post" style="margin-top:1rem;">
                <input type="hidden" name="action" value="save_template">
                <input type="hidden" name="template_key" value="<?= htmlspecialchars($key) ?>">
                <label>عنوان:</label>
                <input type="text" name="title" value="<?= htmlspecialchars($title) ?>" style="width:100%;margin-bottom:0.5rem;">
                <label>متن پیام:</label>
                <textarea name="body" rows="6" style="width:100%;font-family:monospace;direction:rtl;"><?= htmlspecialchars($currentBody) ?></textarea>
                <div style="color:var(--gray-500);font-size:0.8rem;margin:0.5rem 0;">متغیرهای قابل استفاده: <code><?= htmlspecialchars($templateVars[$key] ?? '') ?></code></div>
                <div style="display:flex;gap:0.5rem;">
                    <button type="submit" class="btn-primary btn-sm">💾 ذخیره</button>
                    <button type="submit" formaction="" name="action" value="reset_template" class="btn-sm" onclick="return confirm('بازگردانی به پیش‌فرض؟')">🔄 بازگردانی</button>
                </div>
                <input type="hidden" name="template_key" value="<?= htmlspecialchars($key) ?>">
            </form>
        </details>
        <?php endforeach; ?>
    </div>
</div>

<style>
.tabs .tab-btn { padding: 8px 16px; background: var(--surface-hover); border: none; border-radius: 8px; cursor: pointer; font-weight: 600; transition: 0.2s; }
.tabs .tab-btn.active { background: var(--primary); color: #fff; }
.tabs .tab-btn:hover:not(.active) { background: #cbd5e1; }
.tab-content { display: none; }
.tab-content.active { display: block; }
.btn-sm { padding: 4px 10px; font-size: 0.85rem; border: none; border-radius: 6px; cursor: pointer; }
.btn-danger { background: #dc2626; color: #fff; }
.btn-warning { background: #d97706; color: #fff; }
</style>

<script>
function testConnection() {
    const $span = $('#test-result');
    $span.text('⏳ در حال تست...').css('color', '#64748b');
    $.ajax({
        url: '<?= BASE_URL ?>/admin/api_telegram_test.php',
        method: 'POST',
        dataType: 'json',
        headers: { 'X-CSRF-Token': window.CSRF_TOKEN || '' }
    })
        .done(function(data) {
            if (data.ok) {
                $span.text('✅ متصل: @' + data.username).css('color', '#16a34a');
            } else {
                $span.text('❌ ' + (data.msg || 'خطا')).css('color', '#dc2626');
            }
        })
        .fail(function(xhr) {
            const message = xhr.responseJSON && xhr.responseJSON.msg
                ? xhr.responseJSON.msg
                : 'ارتباط با سرور برقرار نشد. اتصال محلی سامانه را بررسی کنید.';
            $span.text('❌ ' + message).css('color', '#dc2626');
        });
}

function updateBroadcastTargetHelp() {
    const type = $('#broadcastTargetType').val();
    const map = {
        all: ['برای ارسال عمومی خالی بماند', 'برای ارسال عمومی نیازی به مقدار هدف نیست.'],
        car: ['مثلاً 12', 'شناسه خودرو از جدول cars/car_id استفاده می‌شود.'],
        phone: ['مثلاً 09121234567', 'پیام به کاربران ربات با این شماره موبایل ارسال می‌شود.'],
        chat: ['مثلاً 123456789', 'پیام فقط به همین chat_id ارسال می‌شود.']
    };
    $('#broadcastTargetValue').attr('placeholder', map[type][0]);
    $('#broadcastTargetHelp').text(map[type][1]);
}

// تب‌ها
jQueryReady(function($) {
    $('.tab-btn').on('click', function() {
        $('.tab-btn, .tab-content').removeClass('active');
        $(this).addClass('active');
        $('#' + $(this).data('tab')).addClass('active');
    });

    // باز کردن تب بر اساس پارامتر URL
    const urlParams = new URLSearchParams(window.location.search);
    const tab = urlParams.get('tab');
    if (tab) {
        $(`.tab-btn[data-tab="tab-${tab}"]`).trigger('click');
    }
});

function saveBotGate() {
    var $span = $('#bg-result');
    $span.text('⏳ در حال ذخیره...').css('color', '#64748b');
    var data = {
        telegram_botgate_enabled: $('#bg_enabled').prop('checked') ? '1' : '0',
        telegram_botgate_bot_id: $('#bg_bot_id').val(),
        telegram_botgate_api_key: $('#bg_api_key').val()
    };
    $.ajax({
        url: '<?= BASE_URL ?>/admin/api_botgate_save.php',
        method: 'POST',
        contentType: 'application/json',
        dataType: 'json',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.CSRF_TOKEN || '' },
        data: JSON.stringify(data)
    })
    .done(function(d) {
        if (d.ok) {
            $span.text('✅ ' + d.msg).css('color', '#16a34a');
        } else {
            $span.text('❌ ' + (d.msg || 'خطا')).css('color', '#dc2626');
        }
    })
    .fail(function() {
        $span.text('❌ خطای شبکه').css('color', '#dc2626');
    });
}

function startTelegramWorkerNow(btn) {
    var $span = $('#worker-result');
    var $state = $('#worker-state');
    $span.text('⏳ در حال شروع...').css('color', '#64748b');
    if (btn) btn.disabled = true;

    $.ajax({
        url: '<?= BASE_URL ?>/api_telegram_runner.php',
        method: 'POST',
        dataType: 'json',
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': window.CSRF_TOKEN || '' }
    })
    .done(function(d) {
        if (btn) btn.disabled = false;
        if (!d) {
            $span.text('❌ پاسخ نامعتبر').css('color', '#dc2626');
            return;
        }
        if (d.enabled === false) {
            $span.text('⚠️ ابتدا ربات را فعال کنید و توکن را ذخیره کنید.').css('color', '#d97706');
            return;
        }
        if (!d.ok) {
            $span.text('❌ ' + (d.msg || 'اجرای worker ناموفق بود')).css('color', '#dc2626');
            return;
        }
        var running = d.status && d.status.running;
        $span.text(d.started ? '✅ worker اجرا شد' : '✅ worker از قبل در حال اجرا بود').css('color', '#16a34a');
        $state.text(running || d.started ? 'در حال اجرا' : 'در حال شروع...').css('color', '#16a34a');
        setTimeout(function() { window.location.reload(); }, 2500);
    })
    .fail(function() {
        if (btn) btn.disabled = false;
        $span.text('❌ خطای شبکه').css('color', '#dc2626');
    });
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
