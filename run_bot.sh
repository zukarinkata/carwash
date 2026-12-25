#!/bin/sh
# ============================================================
#  ربات تلگرام کارواش — اجرای یک چرخه long-polling
#  (اندروید / KSWeb / Termux / لینوکس)
#
#  نحوه اجرا:
#    sh /sdcard/htdocs/carwash/run_bot.sh
#
#  هر اجرا حدود ۳۵ ثانیه طول می‌کشد (getUpdates با timeout=30).
#
#  تفاوت با run_bot_loop.sh: این فایل یک چرخه اجرا می‌کند و خارج می‌شود؛
#  run_bot_loop.sh در حلقه بی‌نهایت می‌ماند.
#
#  برای اجرای خودکار و دائمی:
#    sh android/install_ksweb_autostart.sh
# ============================================================

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
BOT_SCRIPT="$SCRIPT_DIR/public/bot_poll.php"

# --- یافتن مفسر PHP: متغیر محیطی، سپس مسیرهای رایج، سپس PATH ---
find_php() {
    # اولویت: PHP_BIN یا CARWASH_PHP_CLI که کاربر داده
    for candidate in "$PHP_BIN" "$CARWASH_PHP_CLI"; do
        [ -n "$candidate" ] && [ -x "$candidate" ] && { echo "$candidate"; return 0; }
    done

    # php موجود در PATH (حالت معمول لینوکس / Termux)
    if command -v php >/dev/null 2>&1; then
        command -v php
        return 0
    fi

    # مسیرهای رایج اندروید (KSWeb) که در PATH نیستند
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

PHP_BIN="$(find_php)" || {
    echo "[ERROR] مفسر php پیدا نشد."
    echo "مسیرهای بررسی‌شده: KSWeb، Termux، /usr/bin/php و PATH"
    echo "راه‌حل: مسیر php را صریح بدهید، مثلاً:"
    echo "  PHP_BIN=/data/data/ru.ksweb/files/php/bin/php sh $0"
    exit 1
}

if [ ! -f "$BOT_SCRIPT" ]; then
    echo "[ERROR] اسکریپت ربات پیدا نشد: $BOT_SCRIPT"
    exit 1
fi

echo "[$(date '+%Y-%m-%d %H:%M:%S')] شروع یک چرخه long-polling (php: $PHP_BIN)"
"$PHP_BIN" "$BOT_SCRIPT"
