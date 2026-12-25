# اجرای خودکار ربات تلگرام با MacroDroid / Tasker

این سند نحوه راه‌اندازی اجرای خودکار ربات تلگرام کارواش در اندروید با اپ‌های اتوماسیون را توضیح می‌دهد.

## پیش‌نیازها

- پروژه کارواش در `/sdcard/htdocs/carwash` قرار دارد
- PHP روی اندروید قابل اجرا است (KSWeb یا Termux با `pkg install php`)
- VPN برای دسترسی به `api.telegram.org` روشن است

---

## روش ۱: MacroDroid (توصیه‌شده — رایگان و ساده)

### نصب MacroDroid
از Google Play یا سایت رسمی دانلود کنید: https://www.macrodroid.com/

### ساخت Macro برای اجرای خودکار هنگام بوت

1. **MacroDroid** را باز کنید.
2. **Add Macro** را بزنید.
3. نام Macro را `Carwash Bot` بگذارید.

#### Trigger (راه‌انداز)
4. روی **+** در بخش **Triggers** بزنید.
5. **Device Events** → **Device Boot** را انتخاب کنید.
   - این باعث می‌شود Macro هنگام روشن شدن گوشی اجرا شود.

(اختیاری) یک Trigger اضافه:
- **Regular Interval** → **Every 1 minute** (به‌عنوان fallback اگر پروسس کرش کرد)

#### Action (عملیات)
6. روی **+** در بخش **Actions** بزنید.
7. **Applications** → **Shell Script** را انتخاب کنید.
8. این دستور را وارد کنید:
   ```
   sh /sdcard/htdocs/carwash/run_bot_loop.sh
   ```
9. (اختیاری) تیک **Run in background** را بزنید تا پنجره ترمینال نمایش داده نشود.

#### Test
10. روی **Test** بزنید تا Macro تست شود.
11. **Save** را بزنید.

اکنون ربات هنگام بوت گوشی خودکار شروع می‌شود و در حلقه اجرا می‌شود.

---

## روش ۲: Tasker

### نصب Tasker
از Google Play دانلود کنید (پولی): https://play.google.com/store/apps/details?id=net.dinglisch.android.taskerm

### ساخت Profile

1. **Tasker** را باز کنید.
2. تب **Profiles** را انتخاب کنید.
3. روی **+** بزنید → **Event** → **System** → **Device Boot**.
4. یک Task جدید بسازید به نام `Start Bot`.

#### Task Steps
5. روی **+** بزنید → **System** → **Run Shell**.
6. در فیلد **Command** این را وارد کنید:
   ```
   sh /sdcard/htdocs/carwash/run_bot_loop.sh
   ```
7. تیک **Use Global** را خاموش کنید.
8. (اختیاری) اگر Termux استفاده می‌کنید، این دستور را بنویسید:
   ```
   /data/data/com.termux/files/usr/bin/sh /sdcard/htdocs/carwash/run_bot_loop.sh
   ```
9. **Back** را بزنید تا ذخیره شود.

اکنون ربات هنگام بوت خودکار شروع می‌شود.

---

## روش ۳: Termux:Boot (بهترین برای کاربران Termux)

اگر Termux را نصب کرده‌اید، اپ **Termux:Boot** را نصب کنید:

1. **Termux:Boot** را از F-Droid نصب کنید:
   https://f-droid.org/packages/com.termux.boot/

2. یک‌بار Termux:Boot را باز کنید (تا مجوز را بگیرد).

3. در Termux، این دستورات را بزنید:
   ```sh
   mkdir -p ~/.termux/boot
   cat > ~/.termux/boot/start-carwash-bot << 'EOF'
   #!/data/data/com.termux/files/usr/bin/sh
   termux-wake-lock
   sh /sdcard/htdocs/carwash/run_bot_loop.sh >> /sdcard/htdocs/carwash/bot.log 2>&1 &
   EOF
   chmod +x ~/.termux/boot/start-carwash-bot
   ```

4. `termux-wake-lock` باعث می‌شود اندروید پروسس را kill نکند (CPU بخواب نرود).

اکنون هنگام بوت گوشی، Termux:Boot این اسکریپت را اجرا می‌کند و ربات در حلقه دائمی اجرا می‌شود.

---

## مقایسه روش‌ها

| روش | هزینه | خودکار هنگام بوت | مقاوم در برابر kill | پیچیدگی |
|------|-------|------------------|---------------------|---------|
| MacroDroid | رایگان | ✅ | متوسط | ساده |
| Tasker | پولی | ✅ | متوسط | متوسط |
| Termux:Boot + cron | رایگان | ✅ | بالا (wake-lock) | متوسط |
| اجرای دستی در Termux | رایگان | ❌ | پایین | خیلی ساده |

---

## عیب‌یابی

### «php: command not found»
PHP در PATH نیست. یا Termux را نصب و `pkg install php` بزنید، یا مسیر کامل PHP را در دستور جایگزین کنید:
```
/data/data/ru.ksweb/files/php/bin/php /sdcard/htdocs/carwash/public/bot_poll.php
```
برای پیدا کردن مسیر PHP در KSWeb، در Termux بزنید:
```sh
find /data/data/ru.ksweb -name "php" -type f 2>/dev/null
```

### «Permission denied»
دسترسی ذخیره‌سازی به Termux/MacroDroid بدهید: تنظیمات اندروید → اپ → مجوزها → Storage.

### ربات اجرا می‌شود ولی جواب نمی‌دهد
- VPN را بررسی کنید
- لاگ را ببینید: `cat /sdcard/htdocs/carwash/bot.log`
- در پنل کارواش → ربات تلگرام → «تست اتصال» را بزنید

### گوشی پروسس را kill می‌کند (بهینه‌سازی باتری)
- در تنظیمات اندروید → باتری → بهینه‌سازی باتری → Termux/MacroDroid را استثنا کنید
- اگر Termux استفاده می‌کنید، `termux-wake-lock` را اجرا کنید
