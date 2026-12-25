<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/telegram.php';
require_once __DIR__ . '/../controllers/settlement_controller.php';

$shopName = getSetting('shop_name', 'کارواش');
$workStart = getSetting('work_start', '08:00');
$workEnd = getSetting('work_end', '20:00');
$botUsername = getSetting('telegram_bot_username', '');
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=1180">
    <title>راهنمای ربات <?= htmlspecialchars($shopName) ?></title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: Tahoma, Arial, sans-serif; background: #0b1220; color: #e6ecf7; line-height: 1.7; padding: 1rem; min-width: 900px; }
        .container { max-width: 800px; margin: 1rem auto; background: #121b30; border: 1px solid #263659; border-radius: 16px; padding: 2rem; box-shadow: 0 4px 20px rgba(0,0,0,0.45); }
        h1 { color: #f97316; font-size: 1.8rem; margin-bottom: 0.5rem; }
        h2 { color: #fdba74; font-size: 1.3rem; margin: 1.5rem 0 0.5rem; border-bottom: 2px solid rgba(249,115,22,0.25); padding-bottom: 0.5rem; }
        .header { text-align: center; padding: 1.5rem; background: linear-gradient(135deg, #ea580c, #14213d); color: #fff; border-radius: 12px; margin-bottom: 1.5rem; }
        .header .bot-icon { font-size: 3rem; margin-bottom: 0.5rem; }
        .header p { opacity: 0.9; }
        .bot-link { display: inline-block; background: linear-gradient(135deg, #f97316, #ea580c); color: #fff; padding: 0.8rem 2rem; border-radius: 8px; text-decoration: none; font-weight: 700; margin: 1rem 0; }
        .commands { display: grid; grid-template-columns: 1fr; gap: 0.8rem; margin: 1rem 0; }
        .cmd { display: flex; gap: 1rem; align-items: flex-start; padding: 1rem; background: #131c31; border: 1px solid #263659; border-radius: 10px; border-right: 4px solid #f97316; }
        .cmd-icon { font-size: 1.5rem; }
        .cmd-name { font-weight: 700; color: #fb923c; direction: ltr; text-align: right; }
        .cmd-desc { color: #a9b7cf; font-size: 0.9rem; margin-top: 0.2rem; }
        .status-list { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 0.8rem; margin: 1rem 0; }
        .status-item { padding: 1rem; border-radius: 10px; text-align: center; font-weight: 600; }
        .status-waiting { background: rgba(251,191,36,.14); color: #fbbf24; }
        .status-progress { background: rgba(56,189,248,.14); color: #38bdf8; }
        .status-ready { background: rgba(52,211,153,.14); color: #34d399; }
        .status-delivered { background: rgba(167,139,250,.16); color: #a78bfa; }
        .info-box { background: rgba(59,130,246,.08); border: 1px solid rgba(59,130,246,.25); border-radius: 10px; padding: 1rem; margin: 1rem 0; }
        .info-box strong { color: #60a5fa; }
        .hours { display: inline-block; background: #182442; padding: 0.3rem 1rem; border-radius: 6px; font-weight: 600; }
        code { background: #182442; padding: 2px 8px; border-radius: 6px; color: #fdba74; direction: ltr; display: inline-block; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div class="bot-icon">🤖</div>
            <h1 style="color:#fff;border:none;">راهنمای ربات <?= htmlspecialchars($shopName) ?></h1>
            <p>ربات تلگرام کارواش — رزرو نوبت و اطلاع‌رسانی وضعیت خودرو</p>
            <?php if ($botUsername): ?>
                <a href="https://t.me/<?= htmlspecialchars($botUsername) ?>" class="bot-link" target="_blank">💬 ورود به ربات</a>
            <?php endif; ?>
        </div>

        <div class="info-box">
            <strong>🕐 ساعات کاری:</strong>
            <span class="hours"><?= htmlspecialchars($workStart) ?> تا <?= htmlspecialchars($workEnd) ?></span>
            <br><small style="color:#7c8db0;">ربات خارج از ساعات کاری پیام تعطیلی نشان می‌دهد.</small>
        </div>

        <h2>📱 نحوه شروع</h2>
        <ol style="padding-right: 1.5rem; margin: 0.5rem 0;">
            <li>در تلگرام یوزرنیم ربات را جستجو کنید یا روی لینک ورود به ربات بزنید.</li>
            <li>دستور <code>/start</code> را بفرستید.</li>
            <li>دکمه «📱 ارسال شماره موبایل» را لمس کنید تا شماره شما ارسال شود.</li>
            <li>ربات خودروهای ثبت‌شده با شماره شما را پیدا می‌کند.</li>
            <li>اگر چند خودرو داشتید، یکی را انتخاب کنید.</li>
            <li>حالا می‌توانید از امکانات ربات استفاده کنید!</li>
        </ol>

        <h2>📋 دستورات ربات</h2>
        <div class="commands">
            <div class="cmd">
                <div class="cmd-icon">👤</div>
                <div>
                    <div class="cmd-name">/start</div>
                    <div class="cmd-desc">شروع کار با ربات و نمایش منو</div>
                </div>
            </div>
            <div class="cmd">
                <div class="cmd-icon">📖</div>
                <div>
                    <div class="cmd-name">/help</div>
                    <div class="cmd-desc">نمایش راهنمای دستورات</div>
                </div>
            </div>
            <div class="cmd">
                <div class="cmd-icon">📋</div>
                <div>
                    <div class="cmd-name">/status</div>
                    <div class="cmd-desc">تاریخچه بازدیدهای خودروی شما (با صفحه‌بندی)</div>
                </div>
            </div>
            <div class="cmd">
                <div class="cmd-icon">🚗</div>
                <div>
                    <div class="cmd-name">/mycars</div>
                    <div class="cmd-desc">لیست خودروهای ثبت‌شده با شماره موبایل شما</div>
                </div>
            </div>
            <div class="cmd">
                <div class="cmd-icon">📅</div>
                <div>
                    <div class="cmd-name">/book</div>
                    <div class="cmd-desc">رزرو نوبت جدید (انتخاب سرویس → تاریخ → ساعت)</div>
                </div>
            </div>
            <div class="cmd">
                <div class="cmd-icon">📋</div>
                <div>
                    <div class="cmd-name">/mybookings</div>
                    <div class="cmd-desc">لیست نوبت‌های آینده شما</div>
                </div>
            </div>
            <div class="cmd">
                <div class="cmd-icon">❌</div>
                <div>
                    <div class="cmd-name">/cancel</div>
                    <div class="cmd-desc">لغو آخرین نوبت در انتظار تأیید</div>
                </div>
            </div>
        </div>

        <h2>📊 وضعیت‌های خودرو</h2>
        <p>وقتی خودروی شما در کارواش است، به‌صورت خودکار پیام وضعیت دریافت می‌کنید:</p>
        <div class="status-list">
            <div class="status-item status-waiting">🟡 در صف انتظار<br><small>خودرو ثبت شد</small></div>
            <div class="status-item status-progress">🔵 در حال شستشو<br><small>شروع شد</small></div>
            <div class="status-item status-ready">✅ آماده تحویل<br><small>تمام شد</small></div>
            <div class="status-item status-delivered">✅ تحویل داده شد<br><small>تمام</small></div>
        </div>

        <h2>📅 رزرو نوبت</h2>
        <div class="info-box">
            <strong>مراحل رزرو:</strong>
            <ol style="padding-right: 1.5rem; margin-top: 0.5rem;">
                <li>دستور <code>/book</code> را بفرستید.</li>
                <li>سرویس(های) مورد نظر را با لمس دکمه‌ها انتخاب کنید (✅).</li>
                <li>«➡️ ادامه» را بزنید.</li>
                <li>تاریخ مراجعه را انتخاب کنید (۷ روز آینده).</li>
                <li>ساعت در دسترس را انتخاب کنید.</li>
                <li>«✅ تأیید و رزرو» را بزنید.</li>
            </ol>
            <small style="color:#7c8db0;">نوبت رزرو شده باید توسط اپراتور کارواش تأیید شود.</small>
        </div>

        <h2>❓ سؤالات متداول</h2>
        <div class="info-box">
            <strong>چرا شماره موبایل می‌خواهد؟</strong>
            <p style="margin-top:0.5rem;color:#7c8db0;">برای پیدا کردن خودروهای ثبت‌شده شما در سیستم کارواش. شماره شما فقط برای این کار استفاده می‌شود.</p>
        </div>
        <div class="info-box">
            <strong>خودروی من ثبت نشده است.</strong>
            <p style="margin-top:0.5rem;color:#7c8db0;">لطفاً به کارواش مراجعه کنید تا خودروی شما ثبت شود، سپس می‌توانید از ربات استفاده کنید.</p>
        </div>
        <div class="info-box">
            <strong>چرا ربات جواب نمی‌دهد؟</strong>
            <p style="margin-top:0.5rem;color:#7c8db0;">ممکن است خارج از ساعات کاری باشد. اگر در ساعات کاری هم جواب نمی‌دهد، با کارواش تماس بگیرید.</p>
        </div>

        <div style="text-align:center;margin-top:2rem;padding:1rem;color:#7c8db0;font-size:0.85rem;border-top:1px solid #263659;">
            <?= htmlspecialchars($shopName) ?> — ربات تلگرام
        </div>
    </div>
</body>
</html>
