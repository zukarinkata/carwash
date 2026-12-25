<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAdmin();
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/telegram.php';
require_once __DIR__ . '/../../controllers/settlement_controller.php';

$page_title = 'نگهداری سیستم';
$message = '';
$error = '';

function maintTableCount(string $table, string $where = '1=1'): int {
    global $pdo;
    try {
        $stmt = $pdo->query("SELECT COUNT(*) FROM {$table} WHERE {$where}");
        return (int)$stmt->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

function maintLatest(string $table, string $column): ?string {
    global $pdo;
    try {
        $stmt = $pdo->query("SELECT {$column} FROM {$table} ORDER BY {$column} DESC LIMIT 1");
        $value = $stmt->fetchColumn();
        return $value !== false ? (string)$value : null;
    } catch (Throwable $e) {
        return null;
    }
}

function maintStatusBadge(bool $ok, string $okLabel = 'فعال', string $badLabel = 'نیازمند بررسی'): string {
    $class = $ok ? 'ok' : 'warn';
    $label = $ok ? $okLabel : $badLabel;
    return '<span class="health-badge ' . $class . '">' . htmlspecialchars($label) . '</span>';
}

function maintReadLogTail(string $path, int $lines = 12): array {
    if (!is_file($path) || !is_readable($path)) return [];
    $content = @file($path, FILE_IGNORE_NEW_LINES);
    if (!$content) return [];
    return array_slice($content, -$lines);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'migrate_models') {
        try {
            $sqlFile = __DIR__ . '/../../sql/seed_models.sql';
            if (!is_file($sqlFile)) {
                throw new RuntimeException('فایل seed_models.sql پیدا نشد.');
            }
            $sql = file_get_contents($sqlFile);
            $before = (int)$pdo->query('SELECT COUNT(*) FROM vehicle_models')->fetchColumn();
            $pdo->exec($sql);
            $after = (int)$pdo->query('SELECT COUNT(*) FROM vehicle_models')->fetchColumn();
            $message = 'بانک مدل‌ها به‌روزرسانی شد. تعداد مدل‌ها: ' . number_format($after) . ' (قبل: ' . number_format($before) . ')';
        } catch (Throwable $e) {
            $error = 'خطا در به‌روزرسانی مدل‌ها: ' . $e->getMessage();
        }
    } elseif ($action === 'close_old_shifts') {
        try {
            $result = closeOldShifts();
            if ($result['errors'] > 0) {
                $error = $result['message'];
            } else {
                $message = $result['message'];
            }
        } catch (Throwable $e) {
            $error = 'خطا در بستن شیفت‌های قدیمی: ' . $e->getMessage();
        }
    } elseif ($action === 'telegram_test') {
        $result = tgTestConnection();
        if ($result && ($result['ok'] ?? false)) {
            $message = 'اتصال تلگرام برقرار است: @' . htmlspecialchars($result['username'] ?? 'bot');
        } else {
            $error = 'اتصال تلگرام برقرار نشد. توکن، پروکسی یا اینترنت را بررسی کنید.';
        }
    } elseif ($action === 'fix_encoding') {
        try {
            $result = maintFixMojibake($pdo, false);
            if ($result['fixed'] === 0) {
                $message = 'متن خرابی پیدا نشد؛ همه رکوردها سالم هستند.';
            } else {
                $message = 'اصلاح متن انجام شد. رکوردهای تصحیح‌شده: ' . number_format($result['fixed'])
                    . ($result['merged'] > 0 ? ' | رکورد تکراری ادغام‌شده: ' . number_format($result['merged']) : '')
                    . ' | جداول: ' . implode('، ', $result['tables']);
            }
            if (!empty($result['errors'])) {
                $error = 'برخی رکوردها اصلاح نشدند: ' . implode(' | ', array_slice($result['errors'], 0, 3));
            }
        } catch (Throwable $e) {
            $error = 'خطا در اصلاح متن: ' . $e->getMessage();
        }
    }
}

/**
 * شمارش/اصلاح متن‌های دوبار-انکود شده (mojibake).
 *
 * وقتی داده با اتصالی که `character_set_client` آن latin1 است درج شود،
 * بایت‌های UTF-8 دوباره به‌عنوان latin1 تفسیر و مجدداً انکود می‌شوند؛ نتیجه
 * رشته‌هایی مثل «ØªÛŒÙ¾» است. راه‌حل، برگرداندن بایت‌های اصلی با
 * CONVERT(BINARY(CONVERT(col USING latin1)) USING utf8mb4) است.
 *
 * نکته: اگر نصب دو بار (یک‌بار با اتصال خراب و یک‌بار سالم) انجام شده باشد،
 * ممکن است هم رکورد خراب و هم رکورد سالم هم‌زمان موجود باشند. در ستون‌های
 * UNIQUE، اصلاح ساده باعث خطای Duplicate می‌شود؛ پس اینجا رکورد تکراری ادغام
 * می‌شود: نسخه سالم حذف و نسخه خراب (که ارجاع‌های کلید خارجی را دارد) تصحیح
 * می‌شود. اگر حذف نسخه سالم به‌دلیل ارجاع ممکن نبود، نسخه خراب حذف می‌شود.
 *
 * @param bool $dryRun اگر true باشد فقط شمارش می‌کند و چیزی را تغییر نمی‌دهد.
 * @return array{fixed:int, merged:int, tables:array<string>, errors:array<string>}
 */
function maintFixMojibake(PDO $pdo, bool $dryRun = true): array {
    // ستون‌های متنی فارسی که ممکن است خراب شده باشند.
    // کلید 'unique' مشخص می‌کند ستون یکتا است و نیاز به ادغام تکراری‌ها دارد.
    $targets = [
        'vehicle_type_groups' => ['pk' => 'type_group', 'columns' => ['title' => false]],
        'tiers'               => ['pk' => 'tier_id',    'columns' => ['name' => true]],
        'vehicle_models'      => ['pk' => 'model_id',   'columns' => ['name' => true]],
        'services'            => ['pk' => 'service_id', 'columns' => ['service_name' => true, 'category' => false, 'description' => false]],
        'cars'                => ['pk' => 'car_id',     'columns' => ['model' => false, 'owner_name' => false, 'notes' => false]],
        'car_visits'          => ['pk' => 'visit_id',   'columns' => ['notes' => false]],
        'settings'            => ['pk' => 'setting_key','columns' => ['setting_value' => false, 'description' => false]],
        'inventory_items'     => ['pk' => 'item_id',    'columns' => ['item_name' => false, 'unit' => false]],
        'discounts'           => ['pk' => 'discount_id','columns' => ['description' => false]],
        'telegram_templates'  => ['pk' => 'template_key','columns' => ['title' => false, 'body' => false]],
        'users'               => ['pk' => 'user_id',    'columns' => ['full_name' => false]],
    ];

    // بایت‌های C3/C2 در ابتدای رشته نشانه دوبار-انکود شدن متن فارسی است.
    $fixExpr = static fn(string $col): string =>
        "CONVERT(BINARY(CONVERT(`{$col}` USING latin1)) USING utf8mb4)";

    $fixed = 0;
    $merged = 0;
    $touchedTables = [];
    $errors = [];

    foreach ($targets as $table => $meta) {
        $pk = $meta['pk'];

        foreach ($meta['columns'] as $column => $isUnique) {
            // اگر جدول/ستون وجود نداشت، بی‌صدا رد شو.
            try {
                $pdo->query("SELECT `{$column}` FROM `{$table}` LIMIT 0");
            } catch (Throwable $e) {
                continue;
            }

            $condition = "`{$column}` IS NOT NULL AND `{$column}` <> '' AND HEX(`{$column}`) REGEXP '^(C3|C2)'";

            $count = (int)$pdo->query("SELECT COUNT(*) FROM `{$table}` WHERE {$condition}")->fetchColumn();
            if ($count === 0) continue;

            $fixed += $count;
            $touchedTables[$table] = true;

            if ($dryRun) continue;

            if (!$isUnique) {
                // ستون غیریکتا: اصلاح مستقیم و گروهی
                try {
                    $pdo->exec("UPDATE `{$table}` SET `{$column}` = {$fixExpr($column)} WHERE {$condition}");
                } catch (Throwable $e) {
                    $errors[] = "{$table}.{$column}: " . $e->getMessage();
                }
                continue;
            }

            // ستون یکتا: رکورد به رکورد، با ادغام تکراری‌ها
            $rows = $pdo->query(
                "SELECT `{$pk}` AS pk, `{$column}` AS broken, {$fixExpr($column)} AS fixed_value
                 FROM `{$table}` WHERE {$condition} ORDER BY `{$pk}`"
            )->fetchAll(PDO::FETCH_ASSOC);

            $findDup = $pdo->prepare("SELECT `{$pk}` FROM `{$table}` WHERE `{$column}` = ? AND `{$pk}` <> ? LIMIT 1");
            $deleteRow = $pdo->prepare("DELETE FROM `{$table}` WHERE `{$pk}` = ?");
            $updateRow = $pdo->prepare("UPDATE `{$table}` SET `{$column}` = ? WHERE `{$pk}` = ?");

            foreach ($rows as $row) {
                try {
                    $findDup->execute([$row['fixed_value'], $row['pk']]);
                    $duplicatePk = $findDup->fetchColumn();

                    if ($duplicatePk !== false) {
                        // نسخه سالم تکراری موجود است. اول تلاش برای حذف نسخه سالم
                        // (تا ارجاع‌های رکورد قدیمی حفظ شود)، سپس تصحیح رکورد خراب.
                        try {
                            $deleteRow->execute([$duplicatePk]);
                            $updateRow->execute([$row['fixed_value'], $row['pk']]);
                        } catch (Throwable $inner) {
                            // نسخه سالم قابل حذف نبود (ارجاع دارد) → رکورد خراب را حذف کن.
                            $deleteRow->execute([$row['pk']]);
                        }
                        $merged++;
                        continue;
                    }

                    $updateRow->execute([$row['fixed_value'], $row['pk']]);
                } catch (Throwable $e) {
                    $errors[] = "{$table}.{$column} (#{$row['pk']}): " . $e->getMessage();
                }
            }
        }
    }

    return [
        'fixed'  => $fixed,
        'merged' => $merged,
        'tables' => array_keys($touchedTables),
        'errors' => $errors,
    ];
}

$dbOk = false;
try {
    $dbOk = (bool)$pdo->query('SELECT 1')->fetchColumn();
} catch (Throwable $e) {
    $dbOk = false;
}

// شمارش رکوردهای دارای متن دوبار-انکود برای نمایش در ابزار اصلاح
$mojibakeCount = 0;
try {
    $mojibakeCount = maintFixMojibake($pdo, true)['fixed'];
} catch (Throwable $e) {
    $mojibakeCount = 0;
}

$phpVersion = PHP_VERSION;
$smsEnabled = getSetting('sms_enabled', '0') === '1';
$telegramEnabled = getSetting('telegram_enabled', '0') === '1';
$telegramTokenSet = trim((string)getSetting('telegram_bot_token', '')) !== '';
$telegramUsername = getSetting('telegram_bot_username', '');
$openShiftCount = maintTableCount('shifts', 'status = "open"');
$vehicleModelCount = maintTableCount('vehicle_models');
$carCount = maintTableCount('cars');
$todayVisits = maintTableCount('car_visits', 'DATE(visit_date) = CURDATE()');
$outboxPending = maintTableCount('telegram_outbox', 'sent_at IS NULL');
$outboxErrors = maintTableCount('telegram_outbox', 'error IS NOT NULL AND error <> ""');
$lastTelegramMessage = maintLatest('telegram_messages', 'created_at');
$lastOffset = getSetting('telegram_daily_stats_sent', '');
try {
    $offsetStmt = $pdo->query('SELECT last_offset FROM telegram_update_offset WHERE id = 1');
    $lastOffset = (string)($offsetStmt->fetchColumn() ?: '0');
} catch (Throwable $e) {}

$botLogPath = __DIR__ . '/../../bot.log';
$botLogLines = maintReadLogTail($botLogPath, 14);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <h2><i class="fas fa-screwdriver-wrench"></i> نگهداری سیستم</h2>
</div>

<?php if ($message): ?><div class="alert success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="maintenance-grid">
    <div class="box health-card">
        <h3><i class="fas fa-heart-pulse"></i> وضعیت کلی</h3>
        <div class="health-row"><span>اتصال دیتابیس</span><?= maintStatusBadge($dbOk, 'برقرار', 'قطع') ?></div>
        <div class="health-row"><span>نسخه PHP</span><strong dir="ltr"><?= htmlspecialchars($phpVersion) ?></strong></div>
        <div class="health-row"><span>شیفت‌های باز</span><?= maintStatusBadge($openShiftCount <= 1, (string)$openShiftCount, (string)$openShiftCount . ' مورد') ?></div>
        <div class="health-row"><span>مدل‌های خودرو</span><strong><?= number_format($vehicleModelCount) ?></strong></div>
        <div class="health-row"><span>خودروهای ثبت‌شده</span><strong><?= number_format($carCount) ?></strong></div>
        <div class="health-row"><span>مراجعات امروز</span><strong><?= number_format($todayVisits) ?></strong></div>
    </div>

    <div class="box health-card">
        <h3><i class="fas fa-paper-plane"></i> ارتباطات</h3>
        <div class="health-row"><span>پیامک</span><?= maintStatusBadge($smsEnabled, 'فعال', 'غیرفعال') ?></div>
        <div class="health-row"><span>ربات تلگرام</span><?= maintStatusBadge($telegramEnabled && $telegramTokenSet, 'فعال', 'غیرفعال/ناقص') ?></div>
        <div class="health-row"><span>یوزرنیم ربات</span><strong dir="ltr"><?= $telegramUsername ? '@' . htmlspecialchars($telegramUsername) : '—' ?></strong></div>
        <div class="health-row"><span>آخرین offset</span><strong dir="ltr"><?= htmlspecialchars($lastOffset ?: '0') ?></strong></div>
        <div class="health-row"><span>پیام‌های معلق</span><?= maintStatusBadge($outboxPending === 0, (string)$outboxPending, (string)$outboxPending . ' پیام') ?></div>
        <div class="health-row"><span>خطاهای outbox</span><?= maintStatusBadge($outboxErrors === 0, '0', (string)$outboxErrors) ?></div>
        <div class="health-row"><span>آخرین پیام ثبت‌شده</span><strong dir="ltr"><?= htmlspecialchars($lastTelegramMessage ?: '—') ?></strong></div>
        <div class="health-note"><i class="fas fa-circle-info"></i> با باز بودن پنل، سامانه هر چند ثانیه پیام‌های تلگرام را خودش بررسی می‌کند.</div>
    </div>
</div>

<div class="box">
    <h3><i class="fas fa-toolbox"></i> ابزارهای نگهداری</h3>
    <div class="maintenance-actions">
        <form method="post" onsubmit="return confirm('بانک مدل خودروها به‌روزرسانی شود؟')">
            <input type="hidden" name="action" value="migrate_models">
            <button type="submit" class="btn-primary"><i class="fas fa-car-side"></i> به‌روزرسانی بانک مدل‌ها</button>
            <small>معادل امن اجرای seed مدل‌ها از داخل پنل.</small>
        </form>
        <form method="post" onsubmit="return confirm('شیفت‌های قدیمی بسته شوند؟ جدیدترین شیفت باز می‌ماند.')">
            <input type="hidden" name="action" value="close_old_shifts">
            <button type="submit" class="btn"><i class="fas fa-door-closed"></i> بستن شیفت‌های تکراری</button>
            <small>برای زمانی که چند شیفت باز مانده است.</small>
        </form>
        <form method="post">
            <input type="hidden" name="action" value="telegram_test">
            <button type="submit" class="btn"><i class="fab fa-telegram"></i> تست اتصال تلگرام</button>
            <small>اتصال با توکن/پروکسی فعلی را بررسی می‌کند.</small>
        </form>
        <form method="post" onsubmit="return confirm('متن‌های خراب (به‌هم‌ریخته) در دیتابیس اصلاح شوند؟ پیش از اجرا از دیتابیس بکاپ بگیرید.')">
            <input type="hidden" name="action" value="fix_encoding">
            <button type="submit" class="<?= $mojibakeCount > 0 ? 'btn-primary' : 'btn' ?>">
                <i class="fas fa-language"></i> اصلاح متن‌های به‌هم‌ریخته
                <?php if ($mojibakeCount > 0): ?>(<?= number_format($mojibakeCount) ?>)<?php endif; ?>
            </button>
            <small>
                <?php if ($mojibakeCount > 0): ?>
                    <?= number_format($mojibakeCount) ?> رکورد با متن دوبار-انکود پیدا شد (مثل «ØªÛŒÙ¾»). این ابزار آن‌ها را برمی‌گرداند.
                <?php else: ?>
                    متنی برای اصلاح پیدا نشد؛ همه رکوردها سالم‌اند.
                <?php endif; ?>
            </small>
        </form>
        <a class="btn" href="<?= BASE_URL ?>/bot_help.php"><i class="fas fa-circle-question"></i> راهنمای ربات</a>
        <a class="btn" href="<?= BASE_URL ?>/admin/settings.php"><i class="fas fa-gear"></i> تنظیمات سیستم</a>
        <a class="btn" href="<?= BASE_URL ?>/admin/telegram.php"><i class="fab fa-telegram"></i> پنل ربات</a>
    </div>
</div>

<div class="box">
    <h3><i class="fas fa-file-lines"></i> آخرین خطوط bot.log</h3>
    <?php if (empty($botLogLines)): ?>
        <p style="color:#94a3b8;margin:0;">لاگی برای نمایش پیدا نشد.</p>
    <?php else: ?>
        <pre class="log-box"><?php foreach ($botLogLines as $line): ?><?= htmlspecialchars($line) . "\n" ?><?php endforeach; ?></pre>
    <?php endif; ?>
</div>

<style>
.maintenance-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(300px,1fr)); gap:1rem; }
.health-card h3 { margin-bottom:1rem; }
.health-row { display:flex; align-items:center; justify-content:space-between; gap:1rem; padding:9px 0; border-bottom:1px solid var(--gray-100); }
.health-row:last-child { border-bottom:none; }
.health-row span { color:var(--gray-500); font-size:0.9rem; }
.health-row strong { color:var(--gray-800); }
.health-note { margin-top:10px; color:var(--gray-600); background:var(--gray-50); border:1px solid var(--border); border-radius:8px; padding:9px 10px; font-size:0.84rem; line-height:1.8; }
.health-note i { color:#0284c7; margin-left:6px; }
.health-badge { display:inline-flex; align-items:center; justify-content:center; min-width:72px; padding:3px 10px; border-radius:999px; font-size:0.78rem; font-weight:800; }
.health-badge.ok { background:var(--success-light); color:#34d399; border:1px solid rgba(52,211,153,.3); }
.health-badge.warn { background:var(--warning-light); color:#fbbf24; border:1px solid rgba(251,191,36,.3); }
.maintenance-actions { display:grid; grid-template-columns:repeat(auto-fit,minmax(230px,1fr)); gap:12px; align-items:stretch; }
.maintenance-actions form, .maintenance-actions a { background:var(--gray-50); border:1px solid var(--border); border-radius:12px; padding:12px; display:flex; flex-direction:column; gap:8px; justify-content:center; }
.maintenance-actions a { text-align:center; color:var(--gray-800); font-weight:700; }
.maintenance-actions small { color:var(--gray-500); line-height:1.6; }
.log-box { direction:ltr; text-align:left; white-space:pre-wrap; background:#0f172a; color:#dbeafe; border-radius:10px; padding:12px; max-height:320px; overflow:auto; font-family:Consolas,Monaco,monospace; font-size:0.78rem; }
@media (max-width:600px) { .health-row { align-items:flex-start; flex-direction:column; gap:4px; } }
</style>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
