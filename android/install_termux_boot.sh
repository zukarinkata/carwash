#!/data/data/com.termux/files/usr/bin/sh
# ============================================================
#  اسکریپت راه‌انداز Termux:Boot — اجرای خودکار ربات هنگام بوت اندروید
#
#  نصب:
#    ۱. اپ Termux:Boot را از F-Droid نصب کنید:
#       https://f-droid.org/packages/com.termux.boot/
#    ۲. یک‌بار Termux:Boot را باز کنید (برای گرفتن مجوز).
#    ۳. در Termux این دستور را بزنید:
#       sh /sdcard/htdocs/carwash/android/install_termux_boot.sh
#
#  این اسکریپت فایل ~/.termux/boot/start-carwash-bot را می‌سازد
#  که هنگام بوت گوشی اجرا می‌شود و ربات را در حلقه دائمی شروع می‌کند.
# ============================================================

set -e

BOOT_DIR="$HOME/.termux/boot"
SCRIPT_NAME="start-carwash-bot"
PROJECT_DIR="/sdcard/htdocs/carwash"

echo "=========================================="
echo "  نصب راه‌انداز Termux:Boot"
echo "=========================================="
echo ""

# بررسی نصب Termux:Boot
if [ ! -d "$HOME/.termux" ]; then
    echo "[ERROR] دایرکتوری ~/.termux وجود ندارد."
    echo "آیا Termux را نصب کرده‌اید؟ همچنین Termux:Boot را نصب و یک‌بار باز کنید."
    exit 1
fi

# ساخت دایرکتوری boot
mkdir -p "$BOOT_DIR"

# ساخت اسکریپت راه‌انداز
cat > "$BOOT_DIR/$SCRIPT_NAME" << EOF
#!/data/data/com.termux/files/usr/bin/sh
# اجرای خودکار ربات تلگرام کارواش هنگام بوت
termux-wake-lock
sh $PROJECT_DIR/run_bot_loop.sh >> $PROJECT_DIR/bot.log 2>&1 &
EOF

chmod +x "$BOOT_DIR/$SCRIPT_NAME"

echo "✓ اسکریپت راه‌انداز نصب شد:"
echo "  $BOOT_DIR/$SCRIPT_NAME"
echo ""
echo "اکنون هنگام روشن شدن گوشی، ربات خودکار شروع می‌شود."
echo ""
echo "📋 دستورات مفید:"
echo "  مشاهده لاگ:        cat $PROJECT_DIR/bot.log"
echo "  لاگ زنده:          tail -f $PROJECT_DIR/bot.log"
echo "  توقف ربات:        pkill -f bot_poll.php"
echo "  حذف راه‌انداز:    rm $BOOT_DIR/$SCRIPT_NAME"
echo ""
echo "⚠️  نکته‌ها:"
echo "  - Termux:Boot باید یک‌بار باز شده باشد (مجوز)"
echo "  - بهینه‌سازی باتری برای Termux را غیرفعال کنید"
echo "  - VPN باید روشن باشد"
