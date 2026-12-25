#!/bin/sh
# ============================================================
#  اجرای خودکار ربات تلگرام کارواش روی اندروید (KSWeb)
#
#  KSWeb خودش زمان‌بند ندارد، بنابراین این اسکریپت یک نگهبان (watchdog)
#  نصب می‌کند که مطمئن می‌شود worker دائمی ربات همیشه در حال اجراست.
#
#  نحوه اجرا (از Termux یا هر ترمینال اندروید):
#    sh /sdcard/htdocs/carwash/android/install_ksweb_autostart.sh
#
#  این اسکریپت:
#    ۱. مسیر PHP را پیدا و در فایل تنظیمات ثبت می‌کند
#    ۲. اسکریپت نگهبان carwash_watchdog.sh را می‌سازد
#    ۳. اگر Termux و cron موجود باشند، هر ۲ دقیقه نگهبان را اجرا می‌کند
#    ۴. اگر Termux:Boot نصب باشد، اجرای هنگام بوت را هم تنظیم می‌کند
#
#  توقف:
#    crontab -e   (خط carwash را حذف کنید)
#    rm ~/.termux/boot/start-carwash-bot
# ============================================================

set -u

PROJECT_DIR="${CARWASH_DIR:-/sdcard/htdocs/carwash}"
WORKER_SCRIPT="$PROJECT_DIR/scripts/telegram_worker.php"
WATCHDOG="$PROJECT_DIR/android/carwash_watchdog.sh"
LOG_FILE="$PROJECT_DIR/bot.log"

echo "=========================================="
echo "  نصب اجرای خودکار ربات کارواش (KSWeb)"
echo "=========================================="
echo ""

# ---------- مرحله ۱: بررسی پروژه ----------
if [ ! -f "$WORKER_SCRIPT" ]; then
    echo "[ERROR] فایل worker پیدا نشد: $WORKER_SCRIPT"
    echo "اگر پروژه در مسیر دیگری است:"
    echo "  CARWASH_DIR=/مسیر/پروژه sh \$0"
    exit 1
fi
echo "✓ پروژه پیدا شد: $PROJECT_DIR"

# ---------- مرحله ۲: یافتن مفسر PHP ----------
find_php() {
    for candidate in "${PHP_BIN:-}" "${CARWASH_PHP_CLI:-}"; do
        [ -n "$candidate" ] && [ -x "$candidate" ] && { echo "$candidate"; return 0; }
    done

    if command -v php >/dev/null 2>&1; then
        command -v php
        return 0
    fi

    for candidate in \
        /data/data/ru.ksweb/files/php/bin/php \
        /data/data/ru.ksweb/files/bin/php \
        /data/data/com.termux/files/usr/bin/php \
        /usr/local/bin/php \
        /usr/bin/php
    do
        [ -x "$candidate" ] && { echo "$candidate"; return 0; }
    done

    return 1
}

PHP_PATH="$(find_php)" || {
    echo "[ERROR] مفسر php پیدا نشد."
    echo "اگر KSWeb نصب است، مسیر php آن را بدهید:"
    echo "  PHP_BIN=/data/data/ru.ksweb/files/php/bin/php sh \$0"
    echo "یا در Termux: pkg install php"
    exit 1
}
echo "✓ PHP پیدا شد: $PHP_PATH"

# ---------- مرحله ۳: ساخت اسکریپت نگهبان ----------
cat > "$WATCHDOG" << WATCHDOG_EOF
#!/bin/sh
# نگهبان ربات کارواش — این فایل توسط install_ksweb_autostart.sh ساخته شده است.
# اگر worker در حال اجرا نباشد، آن را در پس‌زمینه شروع می‌کند.

PHP_PATH="$PHP_PATH"
PROJECT_DIR="$PROJECT_DIR"
WORKER_SCRIPT="\$PROJECT_DIR/scripts/telegram_worker.php"
LOG_FILE="\$PROJECT_DIR/bot.log"

# فایل heartbeat در همان مسیری است که PHP به‌عنوان temp استفاده می‌کند،
# پس مسیر را از خود PHP می‌پرسیم (نه حدس زدن TMPDIR).
TMP_DIR="\$("\$PHP_PATH" -r 'echo sys_get_temp_dir();' 2>/dev/null)"
[ -z "\$TMP_DIR" ] && TMP_DIR="\${TMPDIR:-/data/local/tmp}"
STATUS_FILE="\$TMP_DIR/carwash_telegram_worker_status.json"

# اگر worker زنده است (heartbeat جدیدتر از ۹۰ ثانیه)، کاری نکن
if [ -f "\$STATUS_FILE" ]; then
    now=\$(date +%s)
    modified=\$(date -r "\$STATUS_FILE" +%s 2>/dev/null || echo 0)
    age=\$((now - modified))
    if [ "\$age" -lt 90 ]; then
        exit 0
    fi
fi

# اگر پروسه worker در حال اجراست، کاری نکن
if pgrep -f "scripts/telegram_worker.php" >/dev/null 2>&1; then
    exit 0
fi

echo "[\$(date '+%Y-%m-%d %H:%M:%S')] watchdog: شروع worker" >> "\$LOG_FILE"
command -v termux-wake-lock >/dev/null 2>&1 && termux-wake-lock
nohup "\$PHP_PATH" "\$WORKER_SCRIPT" >> "\$LOG_FILE" 2>&1 < /dev/null &
WATCHDOG_EOF

chmod +x "$WATCHDOG" 2>/dev/null || true
echo "✓ نگهبان ساخته شد: $WATCHDOG"

# ---------- مرحله ۴: ثبت در cron (اگر موجود باشد) ----------
if command -v crontab >/dev/null 2>&1; then
    CRON_LINE="*/2 * * * * sh $WATCHDOG"
    EXISTING="$(crontab -l 2>/dev/null | grep -v 'carwash_watchdog.sh' || true)"
    printf '%s\n%s\n' "$EXISTING" "$CRON_LINE" | grep -v '^$' | crontab - 2>/dev/null && \
        echo "✓ cron تنظیم شد: هر ۲ دقیقه بررسی می‌شود" || \
        echo "⚠️  ثبت cron ناموفق بود؛ دستی اجرا کنید: crontab -e"

    # فعال‌سازی سرویس cron در Termux
    if command -v sv-enable >/dev/null 2>&1; then
        sv-enable crond >/dev/null 2>&1 && echo "✓ سرویس crond فعال شد" || true
    fi
else
    echo "⚠️  crontab موجود نیست."
    echo "   در Termux نصب کنید: pkg install cronie termux-services"
    echo "   یا worker را دستی اجرا کنید: sh $WATCHDOG"
fi

# ---------- مرحله ۵: اجرای هنگام بوت (Termux:Boot) ----------
BOOT_DIR="$HOME/.termux/boot"
if [ -d "$HOME/.termux" ]; then
    mkdir -p "$BOOT_DIR"
    cat > "$BOOT_DIR/start-carwash-bot" << BOOT_EOF
#!/data/data/com.termux/files/usr/bin/sh
# اجرای خودکار ربات کارواش هنگام بوت
termux-wake-lock
sh $WATCHDOG
BOOT_EOF
    chmod +x "$BOOT_DIR/start-carwash-bot" 2>/dev/null || true
    echo "✓ اجرای هنگام بوت تنظیم شد: $BOOT_DIR/start-carwash-bot"
    echo "  (نیاز به نصب اپ Termux:Boot از F-Droid و یک‌بار باز کردن آن)"
else
    echo "⚠️  دایرکتوری ~/.termux نیست؛ اجرای هنگام بوت تنظیم نشد."
    echo "   جایگزین: MacroDroid — راهنما در android/macrodroid_instructions.md"
fi

# ---------- مرحله ۶: اجرای اولیه ----------
echo ""
echo "اجرای اولیه نگهبان..."
sh "$WATCHDOG"
sleep 2

if pgrep -f "telegram_worker.php" >/dev/null 2>&1; then
    echo "✓ worker در حال اجراست."
else
    echo "⚠️  worker شروع نشد. لاگ را بررسی کنید: $LOG_FILE"
fi

echo ""
echo "=========================================="
echo "  نصب تمام شد"
echo "=========================================="
echo ""
echo "  یادآوری‌های مهم:"
echo "  ۱. در پنل مدیریت > ربات تلگرام، توکن را وارد و ربات را فعال کنید."
echo "  ۲. مسیر PHP را در همان صفحه ثبت کنید: $PHP_PATH"
echo "  ۳. VPN گوشی باید روشن باشد (تلگرام فیلتر است)."
echo "  ۴. بهینه‌سازی باتری را برای Termux/KSWeb غیرفعال کنید."
echo ""
echo "  مشاهده لاگ:  tail -f $LOG_FILE"
echo "  توقف worker: pkill -f telegram_worker.php"
echo ""
