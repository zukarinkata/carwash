<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAdmin();
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../controllers/settlement_controller.php';

$page_title = 'تنظیمات سیستم';
require_once __DIR__ . '/../../includes/header.php';

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_settings') {
        // فقط تنظیماتی که واقعاً در فرم ارسال شدن ذخیره بشن
        $allowedKeys = ['shop_name', 'shop_phone', 'shop_address', 'num_lanes', 'loyalty_free_count', 'loyalty_scope', 'sms_enabled', 'default_shift_type', 'pricing_mode', 'font_family'];
        $settings = [];
        foreach ($allowedKeys as $key) {
            if (array_key_exists($key, $_POST)) {
                $settings[$key] = trim($_POST[$key]);
            } elseif ($key === 'sms_enabled') {
                // چک‌باکس اگر تیک نخورده باشه در POST نیست
                $settings[$key] = '0';
            }
        }
        if (!empty($settings)) {
            saveSettings($settings);
        }
        $message = 'تنظیمات با موفقیت ذخیره شد.';
    } elseif ($action === 'backup_db') {
        $host = DB_HOST;
        $name = DB_NAME;
        $user = DB_USER;
        $pass = DB_PASS;
        $filename = 'carwash_backup_' . date('Y-m-d_His') . '.sql';

        $cmd = 'mysqldump -h' . escapeshellarg($host) . ' -u' . escapeshellarg($user);
        if ($pass !== '') $cmd .= ' -p' . escapeshellarg($pass);
        $cmd .= ' ' . escapeshellarg($name) . ' 2>/dev/null';

        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        passthru($cmd);
        exit;
    }
}

$allSettings = getAllSettings();
$shop = $allSettings['general'] ?? [];
$ops = $allSettings['operations'] ?? [];
$loyalty = $allSettings['loyalty'] ?? [];
$sms = $allSettings['sms'] ?? [];
$pricing = $allSettings['pricing'] ?? [];

// لیست فونتهای موجود
$fontDir = __DIR__ . '/../assets/font';
$availableFonts = [];
if (is_dir($fontDir)) {
    foreach (glob($fontDir . '/*.ttf') as $f) {
        $name = pathinfo($f, PATHINFO_FILENAME);
        $availableFonts[] = $name;
    }
    sort($availableFonts);
}
$currentFont = $shop['font_family']['setting_value'] ?? 'IREntezar';
?>

<div class="page-header">
    <h2>⚙️ تنظیمات سیستم</h2>
</div>

<?php if ($message): ?><div class="alert success"><?= htmlspecialchars($message) ?></div><?php endif; ?>

<div class="tabs" style="display:flex;gap:8px;margin-bottom:1rem;flex-wrap:wrap;">
    <button class="tab-btn active" data-tab="tab-general">عمومی</button>
    <button class="tab-btn" data-tab="tab-operations">عملیات</button>
    <button class="tab-btn" data-tab="tab-pricing">قیمت‌گذاری</button>
    <button class="tab-btn" data-tab="tab-sms">پیامک</button>
    <button class="tab-btn" data-tab="tab-backup">پشتیبان‌گیری</button>
</div>

<!-- تنظیمات عمومی -->
<div id="tab-general" class="tab-content active">
    <div class="box">
        <h3>🏪 اطلاعات کارواش</h3>
        <form method="post">
            <input type="hidden" name="action" value="save_settings">
            <div class="form-row">
                <div class="form-col">
                    <label>نام کارواش:</label>
                    <input type="text" name="shop_name" value="<?= htmlspecialchars($shop['shop_name']['setting_value'] ?? '') ?>">
                </div>
                <div class="form-col">
                    <label>تلفن:</label>
                    <input type="text" name="shop_phone" value="<?= htmlspecialchars($shop['shop_phone']['setting_value'] ?? '') ?>">
                </div>
                <div class="form-col">
                    <label>آدرس:</label>
                    <input type="text" name="shop_address" value="<?= htmlspecialchars($shop['shop_address']['setting_value'] ?? '') ?>">
                </div>
            </div>
            <div class="form-row" style="margin-top:1rem;">
                <div class="form-col">
                    <label>فونت سیستم:</label>
                    <select name="font_family" id="fontSelect" style="font-size:1rem;padding:8px 12px;">
                        <?php foreach ($availableFonts as $fn): ?>
                            <option value="<?= htmlspecialchars($fn) ?>" <?= $fn === $currentFont ? 'selected' : '' ?>><?= htmlspecialchars($fn) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div id="fontPreview" style="margin-top:0.8rem;padding:1rem;background:var(--gray-50);border-radius:12px;border:1px solid var(--gray-200);">
                        <p style="font-size:1.2rem;margin-bottom:0.3rem;" id="previewText">سلام! این نمونه فونت انتخابی شماست.</p>
                        <p style="font-size:0.9rem;color:var(--gray-500);"> carwash ۱۲۳۴۵۶۷۸۹۰</p>
                    </div>
                </div>
            </div>
            <button type="submit" class="btn-primary">ذخیره تنظیمات</button>
        </form>
    </div>
</div>

<!-- تنظیمات عملیاتی -->
<div id="tab-operations" class="tab-content">
    <div class="box">
        <h3>⚙️ تنظیمات عملیاتی</h3>
        <form method="post">
            <input type="hidden" name="action" value="save_settings">
            <div class="form-row">
                <div class="form-col">
                    <label>تعداد لاین‌های فعال:</label>
                    <input type="number" name="num_lanes" value="<?= htmlspecialchars($ops['num_lanes']['setting_value'] ?? '3') ?>" min="1" max="10">
                </div>
                <div class="form-col">
                    <label>تعداد مراجعات برای سرویس رایگان (وفاداری):</label>
                    <input type="number" name="loyalty_free_count" value="<?= htmlspecialchars($loyalty['loyalty_free_count']['setting_value'] ?? '5') ?>" min="1" max="50">
                </div>
                <div class="form-col">
                    <label>دامنه شمارش وفاداری (مشتریان چند خودرو):</label>
                    <select name="loyalty_scope">
                        <option value="customer" <?= ($loyalty['loyalty_scope']['setting_value'] ?? 'customer') === 'customer' ? 'selected' : '' ?>>کل خودروهای یک مشتری (پیشنهادی)</option>
                        <option value="car" <?= ($loyalty['loyalty_scope']['setting_value'] ?? 'customer') === 'car' ? 'selected' : '' ?>>هر خودرو جداگانه</option>
                    </select>
                    <small style="color:var(--gray-500);display:block;margin-top:4px;line-height:1.6;">در حالت «کل خودروهای یک مشتری»، مراجعات همه خودروهایی که یک شماره تلفن دارند با هم شمرده می‌شود.</small>
                </div>
                <div class="form-col">
                    <label>نوع شیفت پیش‌فرض:</label>
                    <select name="default_shift_type">
                        <option value="morning" <?= ($ops['default_shift_type']['setting_value'] ?? '') === 'morning' ? 'selected' : '' ?>>صبح</option>
                        <option value="evening" <?= ($ops['default_shift_type']['setting_value'] ?? '') === 'evening' ? 'selected' : '' ?>>عصر</option>
                        <option value="full" <?= ($ops['default_shift_type']['setting_value'] ?? '') === 'full' ? 'selected' : '' ?>>تمام‌وقت</option>
                    </select>
                </div>
            </div>
            <button type="submit" class="btn-primary">ذخیره تنظیمات</button>
        </form>
    </div>
</div>

<!-- تنظیمات قیمت‌گذاری -->
<div id="tab-pricing" class="tab-content">
    <div class="box">
        <h3><i class="fas fa-coins"></i> روش قیمت‌گذاری</h3>
        <form method="post">
            <input type="hidden" name="action" value="save_settings">
            <div style="background:var(--gray-50);border-radius:12px;padding:1.5rem;margin-bottom:1rem;">
                <div style="display:flex;flex-direction:column;gap:1rem;">
                    <label style="display:flex;align-items:flex-start;gap:1rem;padding:1rem;background:var(--surface);border:2px solid <?= ($pricing['pricing_mode']['setting_value'] ?? 'group_only') === 'group_only' ? 'var(--primary)' : 'var(--gray-200)' ?>;border-radius:12px;cursor:pointer;transition:all 0.2s;">
                        <input type="radio" name="pricing_mode" value="group_only" <?= ($pricing['pricing_mode']['setting_value'] ?? 'group_only') === 'group_only' ? 'checked' : '' ?> style="margin-top:4px;">
                        <div>
                            <div style="font-weight:700;color:var(--gray-800);margin-bottom:0.3rem;">فقط گروه خودرویی (پیشنهادی)</div>
                            <div style="font-size:0.85rem;color:var(--gray-500);line-height:1.6;">
                                قیمت فقط بر اساس گروه خودرو (سواری داخلی، شاسی خارجی و...) تعیین می‌شود.<br>
                                فیلد «تیپ» در فرم خودرو نادیده گرفته می‌شود.<br>
                                <strong>مناسب برای اکثر کارواش‌ها.</strong>
                            </div>
                        </div>
                    </label>
                    <label style="display:flex;align-items:flex-start;gap:1rem;padding:1rem;background:var(--surface);border:2px solid <?= ($pricing['pricing_mode']['setting_value'] ?? 'group_only') === 'group_and_tier' ? 'var(--primary)' : 'var(--gray-200)' ?>;border-radius:12px;cursor:pointer;transition:all 0.2s;">
                        <input type="radio" name="pricing_mode" value="group_and_tier" <?= ($pricing['pricing_mode']['setting_value'] ?? 'group_only') === 'group_and_tier' ? 'checked' : '' ?> style="margin-top:4px;">
                        <div>
                            <div style="font-weight:700;color:var(--gray-800);margin-bottom:0.3rem;">گروه خودرو + تیپ‌بندی</div>
                            <div style="font-size:0.85rem;color:var(--gray-500);line-height:1.6;">
                                قیمت = قیمت پایه گروه × ضریب تیپ<br>
                                مثلاً: سواری داخلی (۸۰,۰۰۰) × تیپ ۳ (۱.۵) = ۱۲۰,۰۰۰ تومان<br>
                                <strong>برای تفکیک خودروهای لوکس و معمولی در یک گروه.</strong>
                            </div>
                        </div>
                    </label>
                </div>
            </div>
            <button type="submit" class="btn-primary">ذخیره تنظیمات قیمت‌گذاری</button>
        </form>
    </div>
    <div class="box" style="background:var(--info-light);border:1px solid #a5f3fc;">
        <h3 style="color:var(--info);">💡 راهنما</h3>
        <div style="font-size:0.9rem;color:var(--gray-600);line-height:1.8;">
            <p><strong>گروه خودرویی:</strong> تعیین‌کننده قیمت پایه هر سرویس. مثلاً شستشوی سواری داخلی = ۸۰,۰۰۰ تومان</p>
            <p><strong>تیپ خودرو:</strong> ضریب اضافه روی قیمت پایه. فقط در حالت «گروه + تیپ» فعال است.</p>
            <p style="margin-top:0.5rem;">اگر مطمئن نیستید، گزینه <strong>فقط گروه خودرویی</strong> را انتخاب کنید. همیشه می‌توانید بعداً تغییر دهید.</p>
        </div>
    </div>
</div>

<!-- تنظیمات پیامک -->
<div id="tab-sms" class="tab-content">
    <div class="box">
        <h3>📱 تنظیمات پیامک</h3>
        <form method="post">
            <input type="hidden" name="action" value="save_settings">
            <div class="form-row">
                <div class="form-col" style="grid-column:span 2;">
                    <label>
                        <input type="checkbox" name="sms_enabled" value="1" <?= ($sms['sms_enabled']['setting_value'] ?? '0') === '1' ? 'checked' : '' ?>>
                        فعال‌سازی ارسال پیامک
                    </label>
                </div>
            </div>
            <p style="color:var(--gray-500);font-size:0.85rem;">تنظیمات API پیامک در فایل <code>includes/config.php</code> قابل تغییر است.</p>
            <button type="submit" class="btn-primary">ذخیره تنظیمات</button>
        </form>
    </div>
</div>

<!-- پشتیبان‌گیری -->
<div id="tab-backup" class="tab-content">
    <div class="box">
        <h3>💾 پشتیبان‌گیری از پایگاه داده</h3>
        <p style="color:var(--gray-500);margin-bottom:1rem;">فایل SQL پایگاه داده را دانلود کنید.</p>
        <form method="post">
            <input type="hidden" name="action" value="backup_db">
            <button type="submit" class="btn-success"><i class="fas fa-download"></i> دانلود پشتیبان</button>
        </form>
    </div>
</div>

<style>
.tabs .tab-btn { padding: 8px 16px; background: var(--surface-hover); border: none; border-radius: 8px; cursor: pointer; font-weight: 600; transition: 0.2s; }
.tabs .tab-btn.active { background: var(--primary); color: #fff; }
.tabs .tab-btn:hover:not(.active) { background: #cbd5e1; }
.tab-content { display: none; }
.tab-content.active { display: block; }
</style>

<script>
jQueryReady(function($) {
    // Tab switching
    $('.tab-btn').on('click', function() {
        $('.tab-btn, .tab-content').removeClass('active');
        $(this).addClass('active');
        $('#' + $(this).data('tab')).addClass('active');
    });

    // Font preview
    const $fontSelect = $('#fontSelect');
    const $previewText = $('#previewText');
    if ($fontSelect.length && $previewText.length) {
        function loadFont(fontName) {
            $('#dynamicFontStyle').remove();
            if (fontName && fontName !== 'Entezar') {
                $('<style>', { id: 'dynamicFontStyle' })
                    .text(`@font-face { font-family: '${fontName}'; src: url('<?= BASE_URL ?>/assets/font/${fontName}.ttf') format('truetype'); font-display: swap; }`)
                    .appendTo('head');
            }
            $previewText.css('font-family', `'${fontName}', 'Segoe UI', Tahoma, sans-serif`);
        }
        $fontSelect.on('change', function() { loadFont(this.value); });
        loadFont($fontSelect.val());
    }
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
