#!/bin/sh
# ============================================================
#  ربات تلگرام کارواش — اجرای دائمی در حلقه بی‌نهایت
#  (اندروید / KSWeb / Termux / لینوکس)
#
#  نحوه اجرا:
#    sh /sdcard/htdocs/carwash/run_bot_loop.sh
#
#  برای توقف: Ctrl+C یا kill کردن پروسس.
#
#  تفاوت با run_bot.sh: آن یک چرخه اجرا می‌کند و خارج می‌شود؛
#  این فایل تا زمان توقف دستی ادامه می‌دهد (پاسخ real-time).
#
#  گزینه بهتر: سامانه یک worker پس‌زمینه دارد که با باز شدن هر صفحه
#  خودکار اجرا می‌شود (پنل مدیریت > ربات تلگرام > دکمه «شروع worker»).
#  برای اجرای خودکار هنگام بوت: sh android/install_ksweb_autostart.sh
# ============================================================

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
BOT_SCRIPT="$SCRIPT_DIR/public/bot_poll.php"
LOG_FILE="$SCRIPT_DIR/bot.log"

find_php() {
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
    echo "راه‌حل: PHP_BIN=/path/to/php sh $0"
    exit 1
}

if [ ! -f "$BOT_SCRIPT" ]; then
    echo "[ERROR] اسکریپت ربات پیدا نشد: $BOT_SCRIPT"
    exit 1
fi

echo "[$(date '+%Y-%m-%d %H:%M:%S')] شروع ربات تلگرام در حالت دائمی (php: $PHP_BIN)"
echo "برای توقف Ctrl+C را بزنید."
echo ""

# جلوگیری از خواب CPU در اندروید (اگر Termux:API نصب باشد)
command -v termux-wake-lock >/dev/null 2>&1 && termux-wake-lock

fails=0
while :; do
    echo "[$(date '+%Y-%m-%d %H:%M:%S')] --- چرخه جدید ---" >> "$LOG_FILE"

    if "$PHP_BIN" "$BOT_SCRIPT" >> "$LOG_FILE" 2>&1; then
        fails=0
    else
        fails=$((fails + 1))
    fi

    # backoff در صورت خطای متوالی، تا حلقه در خرابی دائمی CPU را نسوزاند
    if [ "$fails" -ge 5 ]; then
        echo "[$(date '+%Y-%m-%d %H:%M:%S')] پنج خطای متوالی — ۶۰ ثانیه توقف." | tee -a "$LOG_FILE"
        sleep 60
        fails=0
    else
        sleep 5
    fi
done
