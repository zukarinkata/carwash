#!/bin/sh
# ============================================================
#  نصب خودکار ربات تلگرام کارواش در Termux (اندروید)
#
#  این اسکریپت:
#  ۱. پکیج‌های لازم (php, cronie, termux-services) را نصب می‌کند
#  ۲. سرویس cron را فعال می‌کند
#  ۳. یک crontab اضافه می‌کند که هر ۱ دقیقه poller را اجرا کند
#  ۴. لاگ را در /sdcard/htdocs/carwash/bot.log ذخیره می‌کند
#
#  نحوه استفاده:
#    ۱. اپ Termux را نصب کنید (از F-Droid: https://f-droid.org/packages/com.termux/)
#    ۲. Termux را باز کنید و بنویسید:
#       sh /sdcard/htdocs/carwash/android/setup_termux.sh
#
#  برای توقف ربات:
#    crontab -r
#
#  برای مشاهده لاگ:
#    cat /sdcard/htdocs/carwash/bot.log
# ============================================================

set -e

PROJECT_DIR="/sdcard/htdocs/carwash"
BOT_SCRIPT="$PROJECT_DIR/public/bot_poll.php"
LOG_FILE="$PROJECT_DIR/bot.log"

echo "=========================================="
echo "  نصب ربات تلگرام کارواش در Termux"
echo "=========================================="
echo ""

# بررسی وجود پروژه
if [ ! -f "$BOT_SCRIPT" ]; then
    echo "[ERROR] فایل ربات پیدا نشد: $BOT_SCRIPT"
    echo "مطمئن شوید پروژه کارواش در $PROJECT_DIR قرار دارد."
    exit 1
fi
echo "✓ پروژه کارواش پیدا شد."

# مرحله ۱: نصب پیش‌نیازها
echo ""
echo "[۱/۴] نصب پکیج‌ها (php, cronie, termux-services)..."
pkg update -y
pkg install -y php cronie termux-services

echo "✓ پکیج‌ها نصب شدند."

# مرحله ۲: فعال‌سازی سرویس‌ها (cron)
echo ""
echo "[۲/۴] فعال‌سازی سرویس cron..."
# termux-services باید source شود
if [ -f "$HOME/.termux/boot/termux-services.sh" ] || sv-enable crond 2>/dev/null; then
    sv-enable crond 2>/dev/null || true
    echo "✓ سرویس cron فعال شد."
else
    echo "⚠️  برای فعال‌سازی خودکار cron هنگام بوت، اپ Termux:Boot را نصب کنید."
    echo "   دانلود: https://f-droid.org/packages/com.termux.boot/"
    echo "   سپس فایل ~/.termux/boot/start-cron ایجاد کنید."
    # شروع دستی crond
    crond 2>/dev/null || true
    echo "✓ crond دستی شروع شد."
fi

# مرحله ۳: تنظیم crontab
echo ""
echo "[۳/۴] افزودن task به crontab (هر ۱ دقیقه)..."

# فایل موقت crontab
CRON_ENTRY="* * * * * php $BOT_SCRIPT >> $LOG_FILE 2>&1"

# اگر قبلاً تنظیم شده، حذف کن
if crontab -l 2>/dev/null | grep -q "$BOT_SCRIPT"; then
    crontab -l 2>/dev/null | grep -v "$BOT_SCRIPT" | crontab -
    echo "✓ تنظیمات قبلی حذف شد."
fi

# افزودن ورودی جدید
(crontab -l 2>/dev/null; echo "$CRON_ENTRY") | crontab -
echo "✓ crontab تنظیم شد."

# مرحله ۴: تست دستی
echo ""
echo "[۴/۴] تست اجرای ربات..."
if php "$BOT_SCRIPT" 2>&1 | head -5; then
    echo ""
    echo "✓ ربات با موفقیت اجرا شد."
else
    echo ""
    echo "⚠️  اجرای تست با خطا مواجه شد. لاگ را بررسی کنید:"
    echo "    cat $LOG_FILE"
fi

# خلاصه نهایی
echo ""
echo "=========================================="
echo "  ✅ نصب کامل شد!"
echo "=========================================="
echo ""
echo "📊 ربات اکنون هر ۱ دقیقه اجرا می‌شود."
echo ""
echo "📋 دستورات مفید:"
echo "  مشاهده لاگ:        cat $LOG_FILE"
echo "  مشاهده لاگ زنده:   tail -f $LOG_FILE"
echo "  لیست cron:        crontab -l"
echo "  توقف ربات:        crontab -r"
echo "  اجرای دستی:        php $BOT_SCRIPT"
echo ""
echo "⚠️  نکته‌ها:"
echo "  - VPN باید روشن باشد (برای دسترسی به api.telegram.org)"
echo "  - برای فعال‌سازی خودکار cron هنگام بوت، Termux:Boot را نصب کنید"
echo "  - اگر Termux بسته شود، cron متوقف می‌شود (مگر با Termux:Boot)"
echo ""
