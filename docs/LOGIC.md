# راهنمای منطق و عملکرد سامانه کارواش (LOGIC)

> این سند مرجع تفصیلی نحوه عملکرد بخش‌های مختلف سامانه کارواش است؛ برای درک سریع معماری، جریان‌های کسب‌وکار، و محل قرارگیری منطق هر قابلیت تهیه شده است. ارجاع‌ها به‌صورت `file_path:line_number` هستند تا به محل کد هدایت کنند.
>
> این سند **راهنمای عملکرد** است، نه گزارش امنیتی. فهرست کوتاه مشکلات امنیتی شناخته‌شده در بخش ۱۵ آمده تا فقط برای پیگیری بعدی در دسترس باشد.

---

## فهرست

1. [نمای کلی معماری](#۱-نمای-کلی-معماری)
2. [مدل داده (۳۵ جدول)](#۲-مدل-داده-۳۵-جدول)
3. [جریان کسب‌وکار اصلی (پذیرش تا تسویه)](#۳-جریان-کسب‌وکار-اصلی-پذیرش-تا-تسویه)
4. [موتور قیمت‌گذاری](#۴-موتور-قیمت‌گذاری)
5. [مدیریت صف و ETA](#۵-مدیریت-صف-و-eta)
6. [کیف پول و تراکنش‌ها](#۶-کیف-پول-و-تراکنش‌ها)
7. [شیفت و تسویه صندوق روزانه](#۷-شیفت-و-تسویه-صندوق-روزانه)
8. [نوبت‌دهی (appointments)](#۸-نوبتدهی-appointments)
9. [ربات تلگرام (ماشین حالت)](#۹-ربات-تلگرام-ماشین-حالت)
10. [اطلاع‌رسانی‌ها (تلگرام + SMS)](#۱۰-اطلاعرسانیها-تلگرام--sms)
11. [سیستم نقش‌ها و کنترل دسترسی](#۱۱-سیستم-نقشها-و-کنترل-دسترسی)
12. [گزارش‌گیری و خروجی اکسل](#۱۲-گزارشگیری-و-خروجی-اکسل)
13. [ممیزی و وفاداری مشتری](#۱۳-ممیزی-و-وفاداری-مشتری)
14. [اجرا و هم‌زمانی (ویندوز/اندروید)](#۱۴-اجرا-و-همزمانی-ویندوزاندروید)
15. [فهرست کوتاه مشکلات امنیتی شناخته‌شده](#۱۵-فهرست-کوتاه-مشکلات-امنیتی-شناختهشده)
16. [نکات توسعه‌دهنده](#۱۶-نکات-توسعهدهنده)
17. [مشتریان چند خودرویی](#۱۷-مشتریان-چند-خودرویی)

---

## ۱. نمای کلی معماری

### ۱.۱ پشته فنی
- **زبان/پلتفرم**: PHP (بدون فریم‌ورک، رویه‌ای/procedural) + MySQL/MariaDB + Telegram Bot API + سامانه پیامک کاوه‌نگار
- **وب‌سرور**: Apache/Nginx (XAMPP در ویندوز، KSWeb/Termux در اندروید)
- **پایگاه داده**: MySQL با `utf8mb4` و `ATTR_EMULATE_PREPARES=false` (includes/db.php:14)
- **فرانت‌اند**: HTML + Chart.js + فونت‌های فارسی IRSans + CSS سفارشی

### ۱.۲ الگوی معماری
سامانه از الگوی **رویه‌ای با لایه‌بندی ساده** پیروی می‌کند (بدون router، بدون DI container):
- همه فایل‌ها مستقیماً از وب‌سرور سرو می‌شوند (هیچ فرونت‌کنترلری وجود ندارد).
- اتصال DB از طریق متغیر سراسری `global $pdo` است که در `includes/db.php` ساخته می‌شود.
- کنترلرها مجموعه‌ای از توابع آزاد هستند (نه کلاس) و با `require_once` بارگذاری می‌شوند.
- احراز هویت مبتنی بر session است (PHP `$_SESSION`).

### ۱.۳ نقشه دایرکتوری

| مسیر | نقش |
|------|-----|
| `includes/` | زیرساخت: اتصال DB، احراز هویت، پیکربندی، header/footer، SMS، تلگرام، تقویم شمسی (jdf)، پلاک‌گذاری، runner، نوتیفیکیشن |
| `controllers/` | ۱۰ کنترلر منطق کسب‌وکار (مراجعه، خودرو، نوبت، تسویه، ربات، وفاداری، موجودی، تخفیف، ممیزی، مشتریان) |
| `public/` | صفحات UI + APIهای JSON (ورودی وب‌سرور اصلی) |
| `public/admin/` | پنل مدیریت (کاربران، تنظیمات، تلگرام، نگهداری) |
| `public/assets/` | CSS، JS (Chart.js، main.js، plate.js)، فونت، وب‌فونت |
| `public/uploads/avatars/` | آواتار کاربران آپلودشده (+ `index.php` محافظ ۴۰۳) |
| `sql/` | اسکیمای کامل (`schema.sql`) + داده مدل‌ها (`seed_models.sql`) + مهاجرت‌ها (`migration_customers.sql`، `migration_hr.sql`) |
| `scripts/` | اسکریپت‌های CLI (`telegram_worker.php`، `migrate_customers.php`) |
| `lib/` | کتابخانه‌های third-party (`SimpleXLSXGen.php`) |
| `docs/` | مستندات (`telegram_bot.md`، همین فایل) |
| `tests/` | تست‌های smoke-test با MockPDO سفارشی |
| `android/` | اسکریپت‌های اندروید (autostart, watchdog) |
| `windows/` | اسکریپت‌های ویندوز (install_task.bat, uninstall_task.bat) |
| ریشه | `install.php`، `run_bot.*`، `run_bot_loop.*` |

### ۱.۴ جریان بارگذاری یک درخواست نمونه
```
/carwash/public/queue.php
  → includes/auth.php  (requireLogin، شروع session)
  → includes/db.php    (ساخت $pdo با PDO)
  → includes/header.php (HTML شروع + منو)
  → controllers/visit_controller.php (توابع getTodayQueue و ...)
  → includes/footer.php (HTML پایان)
```

### ۱.۵ پیکربندی
همه ثابت‌های حساس در `includes/config.php`:
- اتصال DB: `DB_HOST/DB_NAME/DB_USER/DB_PASS` (config.php:6-9)
- پیامک کاوه‌نگار: `SMS_API_KEY/SMS_SENDER/SMS_*_TEMPLATE` (config.php:27-30)
- `BASE_URL` از `$_SERVER['SCRIPT_NAME']` محاسبه می‌شود (config.php:14-24)
- منطقه زمانی `Asia/Tehran` (config.php:3)
- نمایش خطا در محیط توسعه فعال است (config.php:33-35)

تنظیمات قابل‌تغییر در زمان اجرا در جدول `settings` ذخیره می‌شوند و با `getSetting()` (settlement_controller.php:273) خوانده می‌شوند — شامل `shop_name`, `num_lanes`, `loyalty_free_count`, `pricing_mode`, `work_start/end`, `slot_minutes`, `booking_lead_days`، و همه پارامترهای تلگرام.

برای تلگرام، علاوه بر توکن و proxy، کلید `telegram_api_base_url` هم وجود دارد. مقدار پیش‌فرض `https://api.telegram.org/bot` است. اگر یک Bot API Server یا bridge محلی اجرا شود، می‌توان آن را مثلاً به `http://127.0.0.1:8081/bot` تغییر داد تا سامانه به‌جای API رسمی به آن سرویس واسط وصل شود.

---

## ۲. مدل داده (۳۵ جدول)

اسکیمای کامل در `sql/schema.sql`. جداول به‌صورت منطقی گروه‌بندی می‌شوند:

### ۲.۱ جداول هسته کسب‌وکار

| جدول | خط | نقش | نکات کلیدی |
|------|-----|-----|-----------|
| `users` | schema.sql:17 | کاربران سامانه (اپراتور/ادمین/تکنسین/حسابدار) | `password_hash` با bcrypt، `role` از نوع ENUM |
| `customers` | schema.sql:117 | هویت مشتری (پدرِ خودروهای چندگانه) | `phone_number` یونیک (نرمال‌شده) یا `NULL` برای خودروهای بدون تلفن؛ توضیح کامل در بخش ۱۷ |
| `customer_phones` | schema.sql:133 | شماره‌های تماس چندگانهٔ هر مشتری | `phone_number` یونیک در کل سامانه، `is_primary` ← همگام با `customers.phone_number`، FK با `ON DELETE CASCADE` |
| `cars` | schema.sql:148 | خودروهای ثبت‌شده | `plate_number` یونیک، `type_group` + `tier_id` برای قیمت‌گذاری، `wallet_balance`، `customer_id` ← `customers` |
| `services` | schema.sql:171 | کاتالوگ خدمات | `standard_duration_minutes` برای محاسبه ETA |
| `car_visits` | schema.sql:239 | هر مراجعه/شستشو | `status` (waiting/in_progress/ready/delivered/canceled)، `payment_status` (unpaid/paid/partial)، `queue_position`، `lane_number` |
| `visit_services` | schema.sql:257 | خدمات تفکیکی هر مراجعه | PK ترکیبی `(visit_id, service_id)`، `final_price` |
| `visit_payments` | schema.sql:269 | ریز پرداخت‌ها | `payment_method` (cash/POS/wallet/C2C) — یک مراجعه چند پرداخت دارد |

### ۲.۲ جداول قیمت‌گذاری

| جدول | خط | نقش |
|------|-----|-----|
| `vehicle_type_groups` | schema.sql:37 | ۹ گروه خودرو با `price_multiplier` (مثلاً سواری خارجی = ۱.۵×) |
| `tiers` | schema.sql:59 | ۷ تیپ خودرو با `multiplier` (تیپ ۱ = ۱.۰ تا تیپ ۷ = ۳.۰) |
| `vehicle_models` | schema.sql:78 | کاتالوگ مدل‌ها با `type_group` پیش‌فرض |

### ۲.۳ جداول مالی

| جدول | خط | نقش |
|------|-----|-----|
| `shifts` | schema.sql:282 | شیفت‌های اپراتور | `opening_cash`، `closing_cash`، `expected_cash`، `difference` (همه BIGINT برای مبالغ بزرگ) |
| `daily_settlements` | schema.sql:300 | تسویه صندوق روزانه | `UNIQUE(settlement_date, shift_id)`، درآمد تفکیکی نقد/پوز/کیف/C2C |
| `wallet_transactions` | schema.sql:426 | سند تراکنش کیف پول | `type` (credit/debit)، `reason` (topup/payment/refund/adjustment)، `balance_after` برای audit |

### ۲.۴ جداول جانبی

| جدول | خط | نقش |
|------|-----|-----|
| `appointments` | schema.sql:503 | نوبت‌دهی | `service_ids` به‌صورت JSON، وضعیت pending/confirmed/arrived/canceled |
| `inventory_items` | schema.sql:525 | موجودی مصرفی | `quantity`، `min_quantity` برای هشدار کمبود |
| `inventory_transactions` | schema.sql:543 | تراکنش‌های موجودی | type: purchase/usage/adjustment |
| `discounts` | schema.sql:559 | کدهای تخفیف | percentage یا fixed، `max_uses`، بازه اعتبار |
| `discount_targets` | schema.sql:573 | مخاطبان خاص کد تخفیف | اتصال اختیاری کد به `car_id` یا `phone_number`؛ اگر رکورد داشته باشد کد فقط برای همان مخاطبان معتبر است |

### ۲.۵ جداول ربات تلگرام

| جدول | خط | نقش |
|------|-----|-----|
| `telegram_chats` | schema.sql:646 | کاربران ربات | `phone_number`، `car_id`، `state` (ماشین حالت)، `state_data` (JSON)، `is_active` |
| `telegram_admins` | schema.sql:664 | ادمین‌های دریافت‌کننده اطلاع‌رسانی | `chat_id`، `is_active` |
| `telegram_update_offset` | schema.sql:675 | آفست long-polling | ردیف واحد با id=1 |
| `telegram_outbox` | schema.sql:683 | صف پیام‌های معوق ارسالی | `sent_at`، `attempts`، `error` |
| `telegram_messages` | schema.sql:700 | لاگ پیام‌های ورودی/خروجی | direction: in/out |
| `telegram_templates` | schema.sql:717 | قالب‌های متنی قابل ویرایش | `template_key` PK، `body` با `{{var}}` |
| `telegram_broadcasts` | schema.sql:586 | لاگ ارسال پیام دستی | `target_type`, `target_value`, `queued_count`, `created_by` |

### ۲.۶ جداول دیگر

| جدول | خط | نقش |
|------|-----|-----|
| `settings` | schema.sql:326 | تنظیمات کلیدی-مقدار | `setting_group` برای دسته‌بندی |
| `audit_log` | schema.sql:484 | لاگ ممیزی | `old_value`/`new_value` از نوع JSON |
| `parking_notifications` | schema.sql:603 | پل با سامانه پارکینگ | notification_type و is_read |
| `parking_requests` | schema.sql:623 | درخواست‌های پارکینگ | status و carwash_visit_id برای اتصال |
| `notifications` | schema.sql:746 | نوتیفیکیشن‌های درون‌برنامه‌ای پنل (زنگ هدر) | `type`/`title`/`body`/`link`/`is_read` |

---

## ۳. جریان کسب‌وکار اصلی (پذیرش تا تسویه)

این جریان قلب سامانه است. هر مرحله با تابع کنترلر و ارجاع خط نشان داده شده.

### ۳.۱ ثبت خودرو (اگر جدید باشد)
- جستجو با پلاک: `getCarByPlate()` (car_controller.php:7)
- اگر نبود، ساخت: `createCar()` (car_controller.php:27) — مقادیر خالی به `null` تبدیل می‌شوند، `type_group` پیش‌فرض `passenger_domestic`، و اگر مدل در کاتالوگ نباشد به `vehicle_models` اضافه می‌شود (car_controller.php:50-53).

### ۳.۲ ثبت مراجعه جدید — `createVisit()` (visit_controller.php:15)
این تابع در یک **تراکنش DB** اجرا می‌شود (visit_controller.php:17) و این مراحل را طی می‌کند:

1. **محاسبه پوزیشن صف**: `MAX(queue_position)+1` برای همان لاین و امروز (visit_controller.php:23-25)
2. **درج رکورد مراجعه** با وضعیت `waiting` و `payment_status=unpaid` (visit_controller.php:28-37)
3. **استخراج اطلاعات خودرو** (`type_group`, `tier_id`) برای قیمت‌گذاری (visit_controller.php:40-44)
4. **افزودن خدمات تفکیکی** به `visit_services` — اگر `service_ids` نبود، از `service_type` با جداکننده `:` تبدیل می‌کند (visit_controller.php:50-60). برای هر سرویس، قیمت با `getServicePrice()` محاسبه و جمع کل و مدت محاسبه می‌شود (visit_controller.php:73-80).
5. **محاسبه ETA پویا** — مجموع مدت خدمات خودروهای `waiting`/`in_progress` در همان لاین + مدت سرویس جدید (visit_controller.php:84-95) — [جزئیات در بخش ۵]
6. **به‌روزرسانی نهایی** `total_cost` و `estimated_completion_time` (visit_controller.php:98-99)
7. **commit** + لاگ ممیزی (visit_controller.php:101-103)
8. **هوک‌های اطلاع‌رسانی**: `sendWelcomeSMSAsync()` + `tgNotifyVisitStatus($visit_id, 'waiting')` (visit_controller.php:106-109) — این هوک‌ها خارج از تراکنش و در try/catch هستند تا جریان اصلی را نشکنند.

> نکته: پرچم `force_free_service` (visit_controller.php:61) اگر true باشد، قیمت خدمات صفر ثبت می‌شود (برای سرویس رایگان وفاداری).

### ۳.۳ مدیریت صف — `getTodayQueue()` (visit_controller.php:326)
صف امروز را بر اساس `lane_number` سپس `queue_position` مرتب می‌کند و فیلدهای شمسی (`visit_date_shamsi`) را اضافه می‌کند.

### ۳.۴ تغییر وضعیت — `updateVisitStatus()` (visit_controller.php:189)
- ۵ وضعیت مجاز: `waiting`, `in_progress`, `ready`, `delivered`, `canceled` (visit_controller.php:191)
- وضعیت قبلی خوانده می‌شود تا اطلاع‌رسانی تکراری نشود (visit_controller.php:196-201)
- برای `ready`/`delivered` زمان `actual_completion_time` ثبت می‌شود (visit_controller.php:204-206)
- **اگر لغو شود**: `refundVisitOnCancel()` صدا زده می‌شود (visit_controller.php:209-211) — [جزئیات در بخش ۶]
- هوک تلگرام: `tgNotifyVisitStatus()` فقط اگر وضعیت واقعاً تغییر کرده باشد (visit_controller.php:224-226)

### ۳.۵ پرداخت — `addVisitPayment()` (visit_controller.php:122)
در یک تراکنش DB:
1. خواندن `car_id` و `total_cost` مراجعه (visit_controller.php:127-131)
2. **اگر روش = wallet**: با `SELECT ... FOR UPDATE` موجودی قفل می‌شود (visit_controller.php:135)، اگر ناکافی استثنا پرتاب می‌شود، کسر و ثبت سند در `wallet_transactions` (visit_controller.php:142-150)
3. درج رکورد در `visit_payments` (visit_controller.php:154-155)
4. محاسبه مجموع پرداخت‌ها و تعیین `payment_status` جدید (`paid` اگر ≥ total، `partial` اگر > 0) (visit_controller.php:158-171)
5. commit + هوک `tgNotifyAdminsPayment()` (visit_controller.php:173-176)

> نکته: یک مراجعه می‌تواند **چند پرداخت** داشته باشد (مثلاً نقد + کیف پول). `payment_status` هر بار از نو محاسبه می‌شود.

### ۳.۵.۱ اعمال کد تخفیف هنگام پرداخت
در UI صف (`public/queue.php`) اپراتور کد را در فرم پرداخت وارد می‌کند. اعتبارسنجی از `api_discounts.php?action=validate` با `visit_id` انجام می‌شود تا اگر کد هدفمند باشد، مالک همان مراجعه بررسی شود.

در `pay_split` (`public/api_queue.php`) اگر `discount_amount > 0` باشد:
1. کد با `validateDiscount(code, total, car_id, phone_number)` دوباره سمت سرور اعتبارسنجی می‌شود.
2. اگر مبلغ برگشتی با مبلغ ارسال‌شده UI برابر نباشد، درخواست رد می‌شود.
3. `total_cost` مراجعه به مقدار جدید کاهش می‌یابد و یادداشت «تخفیف اعمال‌شده...» در `car_visits.notes` ثبت می‌شود.
4. `applyDiscount()` مقدار `discounts.used_count` را افزایش می‌دهد.
5. `tgNotifyDiscountApplied()` پیام اعمال موفق کد را برای chatهای متصل به همان خودرو در `telegram_outbox` قرار می‌دهد.

> نکته: کدهای بدون رکورد در `discount_targets` عمومی‌اند. اگر برای یک کد حداقل یک مخاطب ثبت شود، همان کد فقط برای همان `car_id` یا `phone_number` معتبر است.

### ۳.۶ بستن شیفت — `closeShift()` (settlement_controller.php:20)
[جزئیات در بخش ۷]

### ۳.۷ تسویه روزانه — `createSettlement()` (settlement_controller.php:120)
[جزئیات در بخش ۷]

### ۳.۸ نمودار جریان کامل
```
پذیرش خودرو (createCar)
   ↓
ثبت مراجعه (createVisit) ──▶ SMS خوش‌آمد + تلگرام وضعیت waiting
   ↓
صف (getTodayQueue) ──▶ تغییر وضعیت توسط اپراتور:
   │   waiting → in_progress ──▶ تلگرام (شروع)
   │   in_progress → ready ──▶ تلگرام (آماده) + SMS آماده
   │   ready → delivered ──▶ تلگرام (تحویل)
   ↓
پرداخت (addVisitPayment) ──▶ تلگرام به مدیر (پرداخت)
   ↓
بستن شیفت (closeShift) ──▶ تلگرام به مدیر (شیفت)
   ↓
تسویه روزانه (createSettlement)
```

---

## ۴. موتور قیمت‌گذاری

### ۴.۱ تابع مرکزی: `getServicePrice()` (visit_controller.php:405)
این تابع قیمت یک خدمت را بر اساس نام سرویس، گروه خودرو و تیپ محاسبه می‌کند. الگوریتم سه‌مرحله‌ای:

1. **قیمت مستقیم گروه**: جستجو در `service_pricing` برای `service_name + type_group` با شرط `valid_to` (visit_controller.php:409-417). اگر یافت شد، این قیمت پایه است.
2. **fallback با ضریب گروه**: اگر قیمت مستقیم نبود، قیمت گروه `passenger_domestic` (مرجع) خوانده و در `price_multiplier` گروه ضرب می‌شود (visit_controller.php:421-437). مثلاً برای `passenger_foreign` ضریب ۱.۵.
3. **اعمال ضریب تیپ**: اگر `tier_id` داده شده باشد، `multiplier` از `tiers` خوانده و ضرب می‌شود (visit_controller.php:444-452) — **اما فقط در حالت `pricing_mode=group_and_tier`**.

> وضعیت فعلی: ضریب تیپ داخل `getServicePrice()` فقط وقتی `settings.pricing_mode = group_and_tier` باشد اعمال می‌شود؛ در حالت `group_only` حتی اگر `tier_id` ارسال شود، قیمت فقط بر اساس گروه خودرو محاسبه می‌شود.

### ۴.۲ جدول گروه‌های خودرو (۹ گروه)
از schema.sql:45-54:

| type_group | عنوان | price_multiplier |
|-----------|-------|-----------------|
| `passenger_domestic` | سواری داخلی | ۱.۰۰ (مرجع) |
| `passenger_foreign` | سواری خارجی | ۱.۵۰ |
| `cross_domestic` | کراس داخلی | ۱.۲۵ |
| `cross_foreign` | کراس خارجی | ۱.۸۸ |
| `frame_domestic` | شاسی داخلی | ۱.۶۳ |
| `frame_foreign` | شاسی خارجی | ۲.۲۵ |
| `pickup_small` | وانت کوچک | ۱.۱۳ |
| `pickup_big` | وانت بزرگ | ۱.۷۵ |
| `motor` | موتورسیکلت | ۰.۵۰ |

### ۴.۳ جدول تیپ‌ها (۷ تیپ)
از schema.sql:66-73: تیپ ۱ = ۱.۰×، تیپ ۲ = ۱.۲×، ... تیپ ۷ = ۳.۰×.

### ۴.۴ تابع قدیمی `calculateServiceCost()` (visit_controller.php:389)
نسخه قدیمی‌تر که `service_type` رشته‌ای با جداکننده `:` می‌گیرد و `getServicePrice` را برای هر سرویس صدا می‌زند. برای سازگاری با صفحات قدیمی نگه داشته شده.

### ۴.۵ نحوه تغییر قیمت‌گذاری
- افزودن/ویرایش قیمت مستقیم: درج در جدول `service_pricing` با `service_id + type_group + price`
- تغییر ضرایب گروه: به‌روزرسانی `vehicle_type_groups.price_multiplier`
- فعال‌سازی تیپ‌گذاری: تنظیم `pricing_mode = 'group_and_tier'` در جدول `settings`

---

## ۵. مدیریت صف و ETA

### ۵.۱ پوزیشن در صف
هر مراجعه یک `queue_position` دارد که **بر اساس لاین** محاسبه می‌شود (visit_controller.php:23-25):
```sql
SELECT COALESCE(MAX(queue_position),0)+1
FROM car_visits
WHERE DATE(visit_date) = ? AND lane_number = ?
```
یعنی هر لاین صف مستقل خود را دارد. تعداد لاین‌ها از `settings.num_lanes` (پیش‌فرض ۳) خوانده می‌شود.

### ۵.۲ محاسبه ETA پویا — (visit_controller.php:84-95)
زمان تخمینی تکمیل بر اساس **مجموع مدت خدمات خودروهای جلویی در همان لاین** محاسبه می‌شود:
```sql
SELECT COALESCE(SUM(s.standard_duration_minutes), 0)
FROM car_visits v
JOIN visit_services vs ON v.visit_id = vs.visit_id
JOIN services s ON vs.service_id = s.service_id
WHERE v.lane_number = ?
  AND v.status IN ('waiting','in_progress')
  AND v.visit_id < ?      -- خودروهای جلوتری
  AND DATE(v.visit_date) = ?
```
سپس: `ETA = now + (waitingMinutes + totalDuration)`

> ویژگی: اگر اپراتور `estimated_completion_time` را دستی وارد کند، آن مقدار اولویت دارد (visit_controller.php:93-95).

### ۵.۳ مدیریت لاین‌ها
- هر مراجعه یک `lane_number` دارد (پیش‌فرض ۱).
- `queue_position` در همان لاین منحصر است.
- نمایش صف در `getTodayQueue()` بر اساس `(lane_number, queue_position)` مرتب می‌شود (visit_controller.php:335).

### ۵.۴ هشدار انتظار طولانی
داشبورد (`public/index.php`) خودروهای با انتظار > ۳۰ دقیقه را با `TIMESTAMPDIFF(MINUTE, visit_date, NOW()) > 30` پیدا می‌کند (index.php:137-146) و در کارت هشدار نمایش می‌دهد.

### ۵.۵ بستن خودکار شیفت‌های قدیمی
`api_close_old_shifts.php` شیفت‌های بازی که قدیمی هستند را می‌بندد — این منطق هم در `api_close_old_shifts.php` و هم در `admin/maintenance.php` پیاده‌سازی شده (تکرار کد).

---

## ۶. کیف پول و تراکنش‌ها

هر خودرو (`cars`) یک `wallet_balance` دارد که در `INT UNSIGNED` ذخیره می‌شود. همه تغییرات در جدول `wallet_transactions` به‌عنوان سند ثبت می‌شوند (audit trail).

### ۶.۱ شارژ — `topUpWallet()` (settlement_controller.php:193)
در یک تراکنش DB:
1. `SELECT wallet_balance FROM cars WHERE car_id = ? FOR UPDATE` — قفل ردیف (settlement_controller.php:198)
2. محاسبه `newBalance = balance + amount` (settlement_controller.php:202)
3. به‌روزرسانی `cars.wallet_balance` (settlement_controller.php:204-205)
4. درج سند در `wallet_transactions` با `type=credit`, `reason=topup`, `balance_after=newBalance` (settlement_controller.php:207-210)
5. commit

> نکته: اگر `amount == 0` برمی‌گردد بدون تغییر (settlement_controller.php:195).

### ۶.۲ کسر — `deductWallet()` (settlement_controller.php:221)
مشابه شارژ اما:
- اگر `amount <= 0` رد می‌شود (settlement_controller.php:223)
- اگر `balance < amount` برمی‌گردد `false` بدون استثنا (settlement_controller.php:231)
- سند با `type=debit` و `reason` قابل‌تنظیم ثبت می‌شود

### ۶.۳ کسر هنگام پرداخت
در `addVisitPayment()` (visit_controller.php:134-151) اگر `method=wallet`:
- موجودی با `FOR UPDATE` قفل و بررسی می‌شود
- اگر ناکافی: **استثنا پرتاب** می‌شود (visit_controller.php:140) → rollback کل تراکنش پرداخت
- کسر با `UPDATE cars SET wallet_balance` + سند `type=debit, reason=payment` (visit_controller.php:143-150)

### ۶.۴ بازگشت وجه هنگام لغو — `refundVisitOnCancel()` (visit_controller.php:237)
وقتی مراجعه لغو می‌شود (status=canceled در `updateVisitStatus`):
1. همه پرداخت‌های مراجعه را بر اساس `payment_method` گروه‌بندی و جمع می‌کند (visit_controller.php:245-248)
2. **پرداخت‌های کیف پول**: به‌صورت خودکار با `topUpWallet()` برمی‌گردند (visit_controller.php:251-254) با `reason=refund` (نکته: تابع `topUpWallet` با reason پیش‌فرض `topup` صدا زده می‌شود — `reason` واقعی در یادداشت ثبت می‌شود).
3. **پرداخت‌های نقد/پوز/C2C**: خودکار برنمی‌گردند — فقط یک یادداشت به `car_visits.notes` اضافه می‌شود که «بازگشت وجه دستی لازم برای: cash=...» (visit_controller.php:257-268) تا اپراتور دستی تسویه کند.

> نکته مهم: وضعیت `payment_status` مراجعه پس از لغو **به `unpaid` تغییر نمی‌کند** — این یک مورد گم‌شده است (یعنی یک مراجعه لغوشده ممکن است همچنان `paid` نشان داده شود در حالی که پول برگشته).

### ۶.۵ تاریخچه — `getWalletHistory()` (settlement_controller.php:251)
تمام تراکنش‌های یک خودرو را با JOIN به `car_visits` (اگر `visit_id` داشته باشد) برمی‌گرداند.

### ۶.۶ موجودی — `getWalletBalance()` (settlement_controller.php:262)
موجودی فعلی را از `cars.wallet_balance` می‌خواند.

### ۶.۷ انتقال بین خودروهای یک مشتری — `transferCustomerWallet()` (customer_controller.php)
کیف پول در سطح **خودرو** می‌ماند، اما مشتری می‌تواند موجودی را بین خودروهای خودش جابه‌جا کند:
- اعتبارسنجی: مبدأ/مقصد باید به **یک** `customer_id` وصل باشند، مبلغ > 0 و ≤ موجودی مبدأ.
- دو ردیف `wallet_transactions` با `reason='adjustment'` (محدودیت ENUM تغییر نکرده) و متن توضیحی ثبت می‌شود؛ هر دو در یک تراکنش DB (`beginTransaction/commit`) تا یا هر دو اعمال شوند یا هیچ‌کدام.
- نقطه فراخوانی: صفحه پروفایل مشتری (`public/customer.php`) و صفحه کیف پول (`public/wallet.php`) — پنل «خودروهای دیگر همین مشتری».

---

## ۷. شیفت و تسویه صندوق روزانه

### ۷.۱ باز کردن شیفت — `openShift()` (settlement_controller.php:11)
یک رکورد در `shifts` با `status=open`، `shift_type` (morning/evening/full) و `opening_cash` درج می‌کند. لاگ ممیزی ثبت می‌شود.

### ۷.۲ بستن شیفت — `closeShift()` (settlement_controller.php:20)
1. خواندن شیفت با `status=open` (settlement_controller.php:22-25)
2. تعیین بازه زمانی: از `start_time` تا `end_time` (یا حالا) (settlement_controller.php:27-28)
3. **محاسبه نقد انتظاری**: `expected_cash = opening_cash + SUM(payments WHERE method=cash AND visit_date BETWEEN start AND end)` (settlement_controller.php:30-36)
4. **محاسبه اختلاف**: `difference = closing_cash - expected_cash` (settlement_controller.php:37)
5. به‌روزرسانی شیفت با `status=closed`, `closing_cash`, `expected_cash`, `difference`, `end_time=NOW()` (settlement_controller.php:39-40)
6. لاگ ممیزی + هوک `tgNotifyAdminsShiftClosed()` (settlement_controller.php:44)

> نکته مهم: کوئری نقد بر اساس `visit_date` (تاریخ مراجعه) است، نه `payment_date` (تاریخ پرداخت). این یعنی اگر پرداختی برای مراجعه دیروز امروز ثبت شده باشد، در شیفت امروز حساب نمی‌شود. این ممکن است متناقض به نظر برسد اما برای تطابق با تسویه روزانه طراحی شده (بخش ۷.۴).

### ۷.۳ بررسی وجود خودرو در صف — `hasCarsInQueue()` (settlement_controller.php:49)
برای جلوگیری از بستن شیفت وقتی خودرو در صف است: شمارش مراجعات `waiting`/`in_progress` امروز.

### ۷.۴ تسویه روزانه — `createSettlement()` (settlement_controller.php:120)
1. `getDailyIncome($date)` (settlement_controller.php:95) — درآمد تفکیکی (نقد/پوز/کیف/C2C) + شمارش مراجعات (paid/unpaid) را از `visit_payments JOIN car_visits WHERE DATE(visit_date)=?` محاسبه می‌کند
2. `cash_difference = actual_cash_counted - cash_income` (settlement_controller.php:123)
3. درج در `daily_settlements` با **`ON DUPLICATE KEY UPDATE`** (settlement_controller.php:125-135) — یعنی تسویه هر روز/شیفت یکتا است و اگر دوباره اجرا شود، به‌روزرسانی می‌شود.

### ۷.۵ نمودار جریان مالی روزانه
```
شروع روز: openShift(opening_cash)
   ↓
ثبت مراجعات + پرداخت‌ها (visit_payments)
   ↓
پایان روز: closeShift(closing_cash)
   │   expected_cash = opening_cash + cash_income
   │   difference = closing_cash - expected_cash
   ↓
تسویه: createSettlement(date, shift_id, actual_cash_counted)
   │   cash_difference = actual_cash_counted - cash_income
   ↓
گزارش: getSettlements / getDailyIncome
```

### ۷.۶ گزارش بدهکاران — `getDebtors()` (settlement_controller.php:420)
مراجعات با `payment_status IN ('unpaid','partial')` و `status IN ('delivered','ready')` — یعنی خودرو تحویل/آماده شده ولی هنوز کامل پرداخت نشده. `remaining = total_cost - paid_amount`.

---

## ۸. نوبت‌دهی (appointments)

### ۸.۱ ساخت نوبت — `createAppointment()` (appointment_controller.php:5)
- اگر `car_id` نبود ولی `plate_number` بود، با پلاک جستجو می‌کند (appointment_controller.php:8-15)
- `service_ids` به‌صورت JSON در `appointments.service_ids` ذخیره می‌شود (appointment_controller.php:23)
- `created_by` از `$_SESSION['user_id']` (appointment_controller.php:28)
- وضعیت پیش‌فرض `pending`

### ۸.۲ وضعیت‌ها
- `pending` — در انتظار تأیید اپراتور
- `confirmed` — تأییدشده توسط اپراتور
- `arrived` — مشتری حاضر شده
- `canceled` — لغو

### ۸.۳ محاسبه اسلات‌های در دسترس — `tgGetAvailableSlots()` (bot_controller.php:1158)
برای رزرو از ربات، اسلات‌ها بر اساس:
- `work_start` / `work_end` (پیش‌فرض ۰۸:۰۰ تا ۲۰:۰۰)
- `slot_minutes` (پیش‌فرض ۳۰ دقیقه)
- `num_lanes` (پیش‌فرض ۳) — **ظرفیت هر اسلات**

محاسبه می‌شوند. یک اسلات **پر** است اگر تعداد نوبت‌های `pending/confirmed/arrived` در آن ≥ `num_lanes` باشد (bot_controller.php:1137-1150).

### ۸.۴ تأیید/لغو — `updateAppointmentStatus()` (appointment_controller.php:61)
با لیست مجاز `['pending','confirmed','arrived','canceled']`.

### ۸.۵ جریان رزرو از ربات
در `tgCreateBooking()` (bot_controller.php:1423) از `state_data` (service_ids, date, time) نوبت می‌سازد و سپس `tgNotifyAdminsNewAppointment()` ادمین‌ها را مطلع می‌کند.

---

## ۹. ربات تلگرام (ماشین حالت)

ربات تلگرام هسته‌ی ناهمگام سامانه است. معماری آن سه‌لایه است:
- **کلاینت API**: `includes/telegram.php` (raw curl)
- **ماشین حالت + هندلرها**: `controllers/bot_controller.php`
- **اسکریپت poller**: `public/bot_poll.php`

### ۹.۱ ماشین حالت
هفت حالت در `bot_controller.php:19-25` تعریف شده و در ستون `telegram_chats.state` ذخیره می‌شوند:

| ثابت | مقدار | کاربرد |
|------|-------|--------|
| `TG_STATE_IDLE` | `idle` | حالت عادی |
| `TG_STATE_AWAITING_PHONE` | `awaiting_phone` | منتظر دریافت شماره موبایل |
| `TG_STATE_AWAITING_CAR` | `awaiting_car` | انتخاب خودرو اگر چندتایی |
| `TG_STATE_AWAITING_SERVICE` | `awaiting_service` | انتخاب سرویس (رزرو) |
| `TG_STATE_AWAITING_DATE` | `awaiting_date` | انتخاب تاریخ (رزرو) |
| `TG_STATE_AWAITING_TIME` | `awaiting_time` | انتخاب ساعت (رزرو) |
| `TG_STATE_AWAITING_CONFIRM` | `awaiting_confirm` | تأیید نهایی (رزرو) |

داده‌های همراه حالت در ستون JSON `state_data` ذخیره می‌شوند. توابع مدیریت:
- `tgGetChat()` (bot_controller.php:125)
- `tgSetChatState()` (bot_controller.php:138)
- `tgUpsertChat()` (bot_controller.php:154)

> نکته: **هیچ مکانیزم انقضای حالت وجود ندارد**. اگر کاربر در وسط `/book` رها کند، state تا ریست دستی باقی می‌ماند.

### ۹.۲ دیسپچر — `tgHandleUpdate()` (bot_controller.php:330)
ورودی poller را به دو مسیر تقسیم می‌کند:
- `tgHandleMessage()` (bot_controller.php:359) — پیام متنی یا contact
- `tgHandleCallbackQuery()` (bot_controller.php:655) — دکمه‌های شیشه‌ای (inline)

### ۹.۳ احراز هویت مشتری
جریان احراز هویت:
1. کاربر `/start` می‌زند → `tgHandleStart()` (bot_controller.php:508) → درخواست شماره با `request_contact`
2. کاربر شماره را می‌فرستد (contact یا متن) → `tgHandlePhoneNumber()` (bot_controller.php:572)
3. نرمال‌سازی شماره با `tgNormalizePhone()` (bot_controller.php:32) — تبدیل +98 به 09...
4. جستجوی خودروهای متعلق به شماره با `tgFindCarsByPhone()` (bot_controller.php:206)
5. اگر یک خودرو: اتصال خودکار با `tgLinkChatToCar()` (bot_controller.php:640)
6. اگر چند خودرو: انتخاب با دکمه (state = `AWAITING_CAR`)

> ⚠️ نکته امنیتی: کاربر می‌تواند شماره را **به‌صورت متن** تایپ کند (نه فقط از طریق `request_contact` تلگرام) — `tgLooksLikePhoneText()` (bot_controller.php:322). این مسیر بدون تأیید مالکیت واقعی شماره است.

### ۹.۴ long-polling — `public/bot_poll.php`
جریان هر چرخه (bot_poll.php:89-135):
1. بررسی فعال بودن ربات (`isTelegramEnabled`)
2. تست اتصال با `tgTestConnection()` (bot_poll.php:68)
3. گرفتن قفل مشترک `carwash_telegram_poll.lock` با `flock(LOCK_EX|LOCK_NB)` (bot_poll.php:27-44)
4. `tgFlushOutbox(20)` پیش از long-polling — ارسال سریع پیام‌های معوق وضعیت صف
5. `offset = tgGetLastOffset() + 1` (bot_poll.php:89)
6. `tgGetUpdates(offset, timeout=30)` — صبر ۳۰ ثانیه (bot_poll.php:91)
7. پردازش هر update در try/catch (bot_poll.php:95-105)
8. به‌روزرسانی offset به `max(update_id)` پس از پردازش همه (bot_poll.php:107-109)
9. `tgFlushOutbox(20)` — ارسال پیام‌های معوق بعد از پردازش updateها (bot_poll.php:117)
10. بررسی خلاصه روزانه (bot_poll.php:126-133)

### ۹.۵ Outbox (صف ارسال معوق)
برای جلوگیری از تأخیر رابط اپراتور، پیام‌های اطلاع‌رسانی به‌جای ارسال مستقیم در صف قرار می‌گیرند:
- `tgEnqueue()` (telegram.php:303) — ابتدا تلاش مستقیم، در شکست به صف
- `tgQueueOutbox()` (telegram.php:320) — فقط صف (deferred) — برای نوتیفیکیشن‌های خودکار
- `tgFlushOutbox()` (telegram.php:343) — ارسال تا ۲۰ پیام در هر چرخه poller

> وضعیت فعلی: outbox حداکثر ۵ تلاش برای هر پیام انجام می‌دهد؛ پیام‌هایی با `attempts >= 5` دیگر در `tgFlushOutbox()` انتخاب نمی‌شوند و خطای `max-attempts-reached` می‌گیرند.

### ۹.۵.۱ آدرس Bot API و پروکسی
`tgApiUrl()` در `includes/telegram.php` آدرس API را از `telegram_api_base_url` می‌سازد. اگر این setting خالی باشد، مقدار پیش‌فرض `https://api.telegram.org/bot` استفاده می‌شود. بنابراین مسیر عادی همچنان مستقیم به API رسمی تلگرام است.

فیلد `telegram_proxy` همچنان فقط برای proxyهایی است که cURL می‌شناسد، مثل `socks5://127.0.0.1:1080` یا `http://127.0.0.1:8080`. لینک‌های MTProto مثل `tg://proxy?...` مستقیم با cURL کار نمی‌کنند. برای سناریوی MTProto باید یک سرویس واسط/Bot API bridge جداگانه اجرا شود و `telegram_api_base_url` به آدرس HTTP همان سرویس تنظیم شود.

فیلد `telegram_proxy` تنها منبع تنظیم پروکسی ربات است و باید به پروکسی قابل دسترس برای PHP اشاره کند.

### ۹.۶ قالب‌های پیام قابل ویرایش
- جدول `telegram_templates` با کلید/مقدار
- `tgGetTemplate()` (telegram.php:423) — خواندن از DB با fallback به پیش‌فرض
- `tgRenderTemplate()` (telegram.php:491) — جایگزینی `{{var}}` و حذف متغیرهای استفاده‌نشده
- `tgSaveTemplate()` (telegram.php:450) — ذخیره با تبدیل newline به `\n` literal
- `tgResetTemplate()` (telegram.php:472) — بازگردانی به پیش‌فرض

قالب‌ها: `welcome`, `status_waiting`, `status_in_progress`, `status_ready`, `status_delivered`, `status_canceled`, `closed`, `booking_confirmed`, `discount_assigned`, `discount_applied`, `broadcast_message`.

### ۹.۶.۱ پیام‌های تخفیف و اطلاع‌رسانی دستی
- `discount_assigned`: متن ارسال کد تخفیف به مشتریان هدفمند با متغیرهای `{{code}}`, `{{value}}`, `{{validity_line}}`, `{{shop_name}}`.
- `discount_applied`: اعلان اعمال موفق کد در پرداخت با `{{code}}`, `{{plate}}`, `{{model_line}}`, `{{amount}}`, `{{total}}`, `{{shop_name}}`.
- `broadcast_message`: قالب عمومی پیام‌های دستی پنل تلگرام با `{{message}}` و `{{shop_name}}`.

ارسال دستی پیام از تب «ارسال پیام» در `public/admin/telegram.php` انجام می‌شود و از `tgQueueBroadcastMessage()` استفاده می‌کند. مخاطب می‌تواند همه کاربران فعال، یک `car_id`، یک شماره موبایل، یا یک `chat_id` باشد. متن در outbox صف می‌شود و خلاصه عملیات در `telegram_broadcasts` ثبت می‌شود.

### ۹.۷ دستورات ربات
**مشتری**: `/start`, `/help`, `/status` (تاریخچه صفحه‌بندی شده), `/mycars`, `/book`, `/mybookings`, `/cancel`
**ادمین**: `/stats`, `/today`, `/queue`, `/revenue`, `/admins`, `/admin` (پنل), `/addadmin CHAT_ID`, `/deladmin CHAT_ID`, `/customer` (سوییچ به حالت مشتری)

### ۹.۸ جریان رزرو نوبت در ربات (فاز ۳)
چهار مرحله با ویرایش پیام درجا (`editMessageText`):
```
/book → انتخاب سرویس (multi-select با toggle ✅)
     → انتخاب تاریخ (N روز آینده شمسی)
     → انتخاب ساعت (اسلات‌های در دسترس)
     → تأیید → tgCreateBooking() → ثبت pending → اطلاع به ادمین‌ها
```
دکمه‌های بازگشت در هر مرحله وجود دارند (`book_back_service`, `book_back_date`).

### ۹.۹ مدیریت ادمین‌ها
- اولین ادمین از پنل وب اضافه می‌شود (`public/admin/telegram.php` با `requireAdmin`)
- `tgIsAdmin()` (bot_controller.php:81) — بررسی در `telegram_admins`
- `/addadmin` و `/deladmin` در ربات توسط هر ادمین قابل اجرا (bot_controller.php:477-497) — بدون تایید/2FA
- `tgGetActiveAdmins()` (bot_controller.php:93) — لیست برای اطلاع‌رسانی‌ها

### ۹.۱۰ خلاصه روزانه خودکار
جایگزین cron در ویندوز: در هر چرخه poll بررسی می‌شود اگر ساعت ≥ `work_end` و امروز هنوز خلاصه نفرستاده (bot_poll.php:126). با ست کردن `telegram_daily_stats_sent` در `settings` از تکرار جلوگیری می‌شود. خلاصه شامل: تعداد بازدید، وضعیت‌ها، نوبت‌ها، درآمد تفکیکی.

---

## ۱۰. اطلاع‌رسانی‌ها (تلگرام + SMS)

### ۱۰.۱ ماتریس اطلاع‌رسانی

| رویداد | دریافت‌کننده | کانال | مستقیم/معوق | تابع |
|--------|-------------|-------|-------------|------|
| ثبت در صف (waiting) | مشتری | تلگرام | معوق (outbox) | `tgNotifyVisitStatus()` bot_controller.php:1042 |
| شروع شستشو (in_progress) | مشتری | تلگرام | معوق | `tgNotifyVisitStatus()` |
| آماده تحویل (ready) | مشتری | تلگرام + SMS | معوق تلگرام + مستقیم SMS | `tgNotifyVisitStatus()` + `sendReadySms()` |
| تحویل (delivered) | مشتری | تلگرام | معوق | `tgNotifyVisitStatus()` |
| لغو (canceled) | مشتری | تلگرام | معوق | `tgNotifyVisitStatus()` |
| ثبت در صف (waiting) | مشتری | SMS | مستقیم | `sendWelcomeSMSAsync()` visit_controller.php:275 |
| پرداخت جدید | مدیران | تلگرام | معوق | `tgNotifyAdminsPayment()` bot_controller.php:1681 |
| بسته شدن شیفت | مدیران | تلگرام | معوق | `tgNotifyAdminsShiftClosed()` |
| نوبت رزرو شده جدید | مدیران | تلگرام | معوق | `tgNotifyAdminsNewAppointment()` bot_controller.php:1460 |
| لغو نوبت | مدیران | تلگرام | معوق | `tgNotifyAdminsNewAppointment(..., 'cancel')` |
| خلاصه روزانه | مدیران | تلگرام | **مستقیم** | `tgSendDailySummary()` |
| ارسال کد تخفیف | مشتریان هدفمند | تلگرام | معوق | `tgSendDiscountToTargets()` |
| اعمال کد تخفیف | مشتری همان مراجعه | تلگرام | معوق | `tgNotifyDiscountApplied()` |
| پیام اطلاع‌رسانی دستی | همه/خودرو/موبایل/chat_id | تلگرام | معوق | `tgQueueBroadcastMessage()` |

### ۱۰.۲ اصول طراحی اطلاع‌رسانی
- **خطای تلگرام هرگز جریان اصلی را نمی‌شکند** — همه هوک‌ها در try/catch پیچیده شده‌اند (مثلاً bot_controller.php:1069-1072)
- **جلوگیری از پیام تکراری** — وضعیت قبلی قبل از آپدیت خوانده می‌شود و اگر تغییری نباشد، اطلاع‌رسانی نمی‌شود (bot_controller.php:1044)
- **یافتن مخاطب مشتری** ابتدا با `telegram_chats.car_id` انجام می‌شود و اگر اتصال خودرو به chat کامل نباشد، شماره موبایل خودرو با شماره‌های احراز شده ربات هم تطبیق داده می‌شود.
- **اگر مشتری ربات را متصل نکرده** یا تلگرام غیرفعال باشد، بی‌صدا رد می‌شود و یک log تشخیصی برای نبود chat فعال ثبت می‌شود.
- **خلاصه روزانه مستقیم** ارسال می‌شود (اولویت بالاتر)، بقیه معوق

### ۱۰.۳ SMS (کاوه‌نگار)
- `includes/sms.php` — با raw curl به `api.kavenegar.com`
- `isSmsEnabled()` (sms.php:13) — از `settings.sms_enabled`
- `sendWelcomeSms()` (sms.php:24) — قالب `carwash-welcome` با tokenهای entryTime/estimatedTime
- `sendReadySms()` (sms.php:86) — قالب `carwash-ready` با tokenهای plate/readyTime
- فقط دو نوع پیامک پیاده‌سازی شده (خوش‌آمد و آماده) — قالب‌ها در `config.php` ثابت‌اند.

### ۱۰.۴ یافتن chat_idهای یک خودرو — `tgFindChatsForCar()` (bot_controller.php:1017)
همه کاربران رباتی که `car_id` مشخص را به شماره موبایلشان متصل کرده‌اند برمی‌گرداند (ممکن است چند نفر یک ماشین را شریک باشند). اگر هیچکس ربات را وصل نکرده باشد، آرایه خالی و اطلاع‌رسانی رد می‌شود.

### ۱۰.۵ لاگ پیام‌ها
`tgLogMessage()` (telegram.php:381) هر پیام ورودی/خروجی را در `telegram_messages` ثبت می‌کند (با direction in/out). در پنل ادمین قابل مشاهده است.

### ۱۰.۶ کد تخفیف هدفمند و پیام دستی
- مدیریت مخاطبان کد در `public/admin/discounts.php` انجام می‌شود. هر کد می‌تواند عمومی بماند یا با افزودن مخاطب به `discount_targets` هدفمند شود.
- افزودن مخاطب می‌تواند با انتخاب خودرو (`car_id`) یا وارد کردن شماره موبایل انجام شود. شماره‌ها در `normalizeDiscountPhone()` نرمال‌سازی می‌شوند.
- ارسال کد با دکمه «ارسال» از `api_discounts.php?action=send_discount` به `tgSendDiscountToTargets()` می‌رسد؛ این تابع chatهای فعال متناظر با خودرو/شماره را پیدا و پیام را در outbox ثبت می‌کند.
- پیام‌های اطلاع‌رسانی غیرتخفیفی از تب «ارسال پیام» پنل تلگرام ارسال می‌شوند. ارسال مستقیم انجام نمی‌شود تا پنل ادمین منتظر Telegram API نماند.

### ۱۰.۷ نوتیفیکیشن‌های درون‌برنامه‌ای (زنگ هدر)
جدول `notifications` (schema.sql:746) برای اطلاع‌رسانی‌های درون‌برنامه‌ای پنل مدیریت استفاده می‌شود. زنگ (🔔) در هدر پنل تعداد نوتیفیکیشن‌های خوانده‌نشده را نشان می‌دهد.
- `includes/notifications.php` — توابع `addNotification()`, `getUnreadNotifications()`, `markNotificationRead()`, `markAllRead()`
- `public/api_notifications.php` — API JSON برای خواندن، خوانده‌شده علامت‌زدن، و حذف
- نوتیفیکیشن‌ها توسط بخش‌های مختلف سامانه (مثلاً صف، پرداخت، شیفت) اضافه می‌شوند

---

## ۱۱. سیستم نقش‌ها و کنترل دسترسی

### ۱۱.۱ نقش‌ها
چهار نقش در `users.role` (schema.sql:21) تعریف شده:
- `admin` — دسترسی کامل
- `operator` — پذیرش و عملیات روزانه
- `technician` — فنی
- `accountant` — مالی

### ۱۱.۲ توابع بررسی نقش (includes/auth.php)
- `isAdmin()` (auth.php:125) — فقط admin
- `isOperator()` (auth.php:129) — admin یا operator
- `isTechnician()` (auth.php:133) — admin یا technician
- `isAccountant()` (auth.php:137) — admin یا accountant

> الگو: admin همیشه در همه گروه‌ها حضور دارد (به‌عنوان سوپر‌یوزر).

### ۱۱.۳ توابع نگهبان (guard)
- `requireLogin()` (auth.php:144) — هدایت به login.php اگر لاگین نباشد
- `requireAdmin()` (auth.php:168) — requireLogin + بررسی admin
- `requireOperator()` (auth.php:175), `requireTechnician()` (auth.php:182), `requireAccountant()` (auth.php:189)

### ۱۱.۴ ورود/خروج
- `loginUser()` (auth.php:96) — ست کردن session + `session_regenerate_id(true)` (ضد fixation) + لاگ ممیزی
- `logoutUser()` (auth.php:109) — پاک کردن session + `session_destroy()` + لاگ ممیزی

### ۱۱.۵ پوشش کنترل دسترسی
پوشش نقش‌ها اکنون به این صورت است:
- `admin/*`, `api_inventory.php`, `admin/api_models_by_group.php` — `requireAdmin` ✅
- `api_queue.php` — `requireLogin` + بررسی per-action `isOperator` برای عملیات تغییردهنده ✅
- صفحات و APIهای مالی (`settlement.php`, `reports.php`, `wallet.php`, `debtors.php`, `export*`, `api_reports.php`) — `requireAccountant` ✅
- نوبت‌دهی و افزودن مدل (`appointments.php`, `api_appointments.php`, `api_add_vehicle_model.php`) — `requireOperator` ✅
- guardهای نقش برای endpointهای JSON پاسخ ۴۰۳ JSON برمی‌گردانند، نه redirect HTML.
- `print_receipt.php`, `visit_details.php`, `invoice_preview.php` هنوز فقط `requireLogin` دارند و در صورت نیاز می‌توانند با سیاست نقش جداگانه سخت‌گیرتر شوند.

---

## ۱۲. گزارش‌گیری و خروجی اکسل

### ۱۲.۱ توابع گزارش (controllers/visit_controller.php)
- `getSummaryReport(from, to)` (visit_controller.php:459) — تعداد مراجعات، جمع total_cost، جمع درآمد
- `getOperationalSummary(from, to)` (visit_controller.php:475) — نرخ وصول، unpaid/partial/canceled، میانگین زمان تکمیل
- `getVisitsInRange(from, to)` (visit_controller.php:507) — لیست مراجعات با خدمات و پرداخت
- `getIncomeByPeriod(period, start, end)` (visit_controller.php:532) — گروه‌بندی daily/weekly/monthly
- `getPopularServices(from, to)` (visit_controller.php:587) — سرویس‌های پرتقاضا
- `getPeakHours(from, to)` (visit_controller.php:630) — ساعات و روزهای پیک

### ۱۲.۲ خروجی اکسل
کتابخانه `SimpleXLSXGen.php` (در ریشه پروژه) برای تولید فایل `.xlsx` استفاده می‌شود. توابع تولید داده در `controllers/settlement_controller.php`:
- `getVisitsForExport()` (settlement_controller.php:314)
- `getPaymentsForExport()` (settlement_controller.php:356)
- `getCarsForExport()` (settlement_controller.php:388)
- `getSettlementsForExport()` (settlement_controller.php:506)
- `getShiftsForExport()` (settlement_controller.php:537)
- `getWalletTransactionsForExport()` (settlement_controller.php:575)

همه توابع خروجی، تاریخ‌ها را با `jdate()` به شمسی تبدیل و برچسب‌های فارسی (مثلاً «در انتظار»، «پرداخت شده») اعمال می‌کنند.

### ۱۲.۳ endpointهای خروجی
- `public/export.php` — انتخاب نوع گزارش و بازه
- `public/export_view.php` — پیش‌نمایش در مرورگر
- `public/export_download.php` — دانلود فایل اکسل

### ۱۲.۴ داشبورد (`public/index.php`)
داشبورد اصلی شامل:
- کارت‌های آماری (در صف، آماده، درآمد، مراجعات، کل خودروها، میانگین)
- نمودارهای Chart.js (درآمد ۷ روز، مراجعات ۷ روز، وضعیت پرداخت، توزیع سرویس)
- وضعیت شیفت فعال
- هشدار انتظار طولانی (> ۳۰ دقیقه)
- هشدار بدهکاران (`getDebtorsSummary()` settlement_controller.php:442)
- آخرین ۵ مراجعه امروز
- بروزرسانی خودکار هر ۳۰ ثانیه با AJAX به `api_dashboard.php` (index.php:418-436)

---

## ۱۳. ممیزی و وفاداری مشتری

### ۱۳.۱ لاگ ممیزی — `logAudit()` (audit_controller.php:4)
هر تغییر مهم در یک رکورد ثبت می‌شود:
- پارامترها: `action`, `entity_type`, `entity_id`, `old_value`, `new_value` (JSON), `ip_address`
- `user_id` از `$_SESSION` (audit_controller.php:10)
- در `try/catch` — خطای لاگ‌گذاری جریان اصلی را نمی‌شکند (audit_controller.php:18-20)

**رویدادهای لاگ‌شده**: `login`, `logout`, `create` (visit), `delete` (visit), `open_shift`, `close_shift`.

> کاستی: نه همه عملیات مهم لاگ می‌شوند (مثلاً پرداخت، شارژ کیف پول، تغییر وضعیت لاگ ممیزی ندارند).

### ۱۳.۲ مشاهده لاگ — `getAuditLog()` (audit_controller.php:23)
با فیلتر تاریخ، نوع موجودیت و محدودیت تعداد.

### ۱۳.۳ وفاداری — `controllers/loyalty_controller.php`
- `getCompletedVisitsCount(car_id)` (loyalty_controller.php:4) — شمارش مراجعات `delivered`/`ready` با `payment_status=paid`
- `getLoyaltyFreeCount()` (loyalty_controller.php:12) — از `settings.loyalty_free_count` (پیش‌فرض ۵) با cache
- `isEligibleForFreeService(car_id)` (loyalty_controller.php:24) — `count > 0 && count % N == 0` — یعنی هر N مراجعه، یک سرویس رایگان

**دامنه شمارش (`settings.loyalty_scope`)** — بخش ۱۷:
- `customer` (پیش‌فرض): همه خودروهای یک مشتری با هم شمرده می‌شوند (`getLoyaltyVisitCount()` → `getCompletedVisitsCountForCustomer()`).
- `car`: شمارش هر خودرو جداگانه (رفتار قدیمی).
- `getLoyaltyProgress()` مقدار `scope` را هم برمی‌گرداند تا UI بشمارد «۳ از ۵ مراجعه».

> نحوه اعمال: در `createVisit()` با پرچم `force_free_service` قیمت خدمات صفر می‌شود (visit_controller.php:61, 73). این پرچم باید در لایه UI بر اساس `isEligibleForFreeService()` ست شود.

---

## ۱۴. اجرا و هم‌زمانی (ویندوز/اندروید)

### ۱۴.۱ روش‌های اجرای ربات

| روش | فایل | پلتفرم | توضیح |
|------|------|--------|------|
| Task Scheduler | `run_bot.bat` | ویندوز | هر ۱ دقیقه، اجرای یک‌باره |
| حلقه CMD | `run_bot_loop.bat` | ویندوز | حلقه بی‌نهایت با `timeout /t 5` و backoff |
| اسکریپت دستی | `run_bot.sh` | اندروید/لینوکس | اجرای یک‌باره |
| حلقه Termux | `run_bot_loop.sh` | اندروید | حلقه با `termux-wake-lock` و backoff |
| cron Termux | `android/install_ksweb_autostart.sh` | اندروید | watchdog هر ۲ دقیقه |
| Termux:Boot | `android/install_ksweb_autostart.sh` | اندروید | اجرای هنگام بوت |

### ۱۴.۲ Worker و Runner

**Worker** (`scripts/telegram_worker.php`): اسکریپت CLI دائمی که long-polling تلگرام را اجرا می‌کند. در `tmp` فایل heartbeat (`carwash_telegram_worker_status.json`) و لاگ writes می‌کند. با `flock` از اجرای هم‌زمان جلوگیری می‌شود.

**Runner** (`includes/telegram_runner.php`): تابع PHP که worker را از طریق `popen` در پس‌زمینه شروع می‌کند. در `footer.php:191` هر ۶۰ ثانیه فراخوانی می‌شود تا مطمئن شود worker در حال اجراست. فقط از صفحات وب (نه CLI) فراخوانی می‌شود.

**Autostart**:
- **ویندوز**: `windows/install_task.bat` یک Scheduled Task با `schtasks /create /sc onlogon` می‌سازد که `run_bot.bat` را هنگام ورود کاربر اجرا می‌کند.
- **اندروید**: `android/install_ksweb_autostart.sh` یک watchdog script می‌سازد که هر ۲ دقیقه توسط cron بررسی می‌شود و worker را اگر نباشد شروع می‌کند. Termux:Boot هم تنظیم می‌شود.

### ۱۴.۳ قفل هم‌زمانی — `botLock()` (bot_poll.php:27)
- فایل مشترک CLI و وب: `sys_get_temp_dir()/carwash_telegram_poll.lock`
- `flock(LOCK_EX | LOCK_NB)` — قفل انحصاری غیرمسدود
- PID در فایل نوشته می‌شود (bot_poll.php:37)
- `register_shutdown_function` قفل را در پایان آزاد می‌کند (bot_poll.php:39-42)
- اگر قفل گرفته نشود: «اجرای دیگری از ربات در حال کار است» و `exit(0)` (bot_poll.php:78-82)

> وضعیت فعلی: poller وب (`api_telegram_poll.php`) و poller CLI (`bot_poll.php`) از یک lock مشترک استفاده می‌کنند، بنابراین هم‌پوشانی بین اجرای وب و CLI کنترل می‌شود.

### ۱۴.۴ تنظیمات ساعات کاری
- `work_start` / `work_end` (پیش‌فرض ۰۸:۰۰-۲۰:۰۰) در `settings`
- `tgIsWorkHour()` (bot_controller.php:59) — بررسی `now` در بازه
- خارج ساعات کاری: ربات پیام تعطیلی (`closed` template) می‌دهد
- خلاصه روزانه وقتی ساعت ≥ `work_end` ارسال می‌شود

### ۱۴.۵ نکات ویندوز
- مسیر PHP به‌صورت خودکار از `CARWASH_PHP_CLI` env، سپس XAMPP/Wamp64/Laragon، سپس `where`، سپس `PATH` جستجو می‌شود (运行_bot.bat).
- `run_bot_loop.bat` حلقه بی‌نهایت با `timeout /t 5` و backoff در صورت خطای متوالی (۵ بار → ۶۰ ثانیه توقف).
- Task Scheduler با `schtasks /create /sc onlogon /ri 1 /du 9999:59 /rl highest` ثبت می‌شود.

### ۱۴.۶ نکات اندروید
- VPN باید روشن باشد (تلگرام فیلتر است)
- بهینه‌سازی باتری باید برای Termux/KSWeb استثنا شود
- `termux-wake-lock` جلوی خواب CPU را می‌گیرد
- watchdog از `nohup ... < /dev/null &` استفاده می‌کند تا stdin بسته باشد (برای cron لازم است)
- `android/install_ksweb_autostart.sh` watchdog را می‌سازد و در cron ثبت می‌کند

### ۱۴.۷ فایل لاگ
`bot.log` در ریشه پروژه — شامل خطاهای اتصال و چرخه‌های poll. در پنل نگهداری قابل مشاهده. (نباید در webroot عمومی باشد — بخش ۱۵)

---

## ۱۵. فهرست کوتاه مشکلات امنیتی شناخته‌شده

> این فهرست صرفاً برای **پیگیری بعدی** است. راه‌حل‌ها در این سند نیامده. شدت: 🔴 بحرانی، 🟠 بالا، 🟡 متوسط، 🟢 پایین.

### ۱۵.۱ 🔴 بحرانی (فوری)
- [x] **`public/user_manager.php`** — فایل حذف شد.
- [x] **`install.php`** — بدون احراز هویت از وب قابل دسترسی. ریست ادمین اکنون فقط با `?reset_admin=1` GET param امکان‌پذیر است (install.php).
- [x] **نبود کامل CSRF** — `auth.php` اکنون توکن CSRF می‌سازد و همه درخواست‌های mutating پشت `requireLogin()` را اعتبارسنجی می‌کند؛ `header.php` توکن را به فرم‌های POST و `fetch`های POST/PUT/PATCH/DELETE تزریق می‌کند.
- [x] **اعتبار DB ضعیف** — `config.php` اکنون از envهای `CARWASH_DB_HOST/NAME/USER/PASS` پشتیبانی می‌کند. برای production باید کاربر DB محدود و رمز قوی از env تنظیم شود؛ fallback محلی برای سازگاری نصب باقی مانده است.
- [x] **`display_errors=1` در محیط تولید** — نمایش خطاها پیش‌فرض خاموش است و فقط با `CARWASH_DEBUG=1` روشن می‌شود.

### ۱۵.۲ 🟠 بالا
- [x] **افشای سورس کنترلر** — `ca.txt` حذف شد.
- [ ] **اعتبار پیش‌فرض در فایل عمومی** — `public/untitled.txt:46-48` حاوی هش bcrypt کاربر `admin/admin123`.
- [ ] **IDOR** — `print_receipt.php:10`, `visit_details.php`, `api_queue.php:192`, `wallet.php:18` — هر کاربر داده هر خودرو/مراجعه را می‌بیند.
- [x] **نقش ناکافی برای داده مالی** — صفحات/APIهای مالی اکنون `requireAccountant` دارند و لینک‌های مالی در منو فقط برای نقش حسابدار/ادمین نمایش داده می‌شوند.
- [x] **قفل دوگانه poller** — `bot_poll.php` و `api_telegram_poll.php` اکنون از `carwash_telegram_poll.lock` مشترک استفاده می‌کنند.
- [x] **outbox بدون max-attempts** — `tgFlushOutbox()` اکنون فقط پیام‌های `attempts < 5` را انتخاب می‌کند و تلاش پنجم را با `max-attempts-reached` علامت می‌زند.
- [x] **توکن تلگرام در plaintext** — فیلد توکن در پنل تلگرام اکنون `type="password"` و `autocomplete="new-password"` دارد.

### ۱۵.۳ 🟡 متوسط
- [ ] **جعل هویت با تایپ شماره** — `bot_controller.php:408-417` — کاربر می‌تواند شماره موبایل را به‌صورت متن بفرستد (نه فقط `request_contact`) بدون تأیید مالکیت.
- [ ] **`/addadmin` و `/deladmin` بدون تایید/2FA/audit** — `bot_controller.php:477-497` — هر ادمین می‌تواند ادمین اضافه/حذف کند.
- [ ] **callback_query بدون بررسی `is_active`** — `bot_controller.php:655` — کاربر مسدودشده با دکمه‌ها دسترسی دارد.
- [x] **Command injection پتانسیل در backup** — آرگومان‌های `mysqldump` در `admin/settings.php` با `escapeshellarg()` ساخته می‌شوند.
- [x] **`make_admin.php` عمومی** — `public/make_admin.php` حذف شد.
- [x] **ALTER TABLE در فلوی ورود** — حذف شد.
- [x] **فایل‌های ریشه قابل وب** — `.htaccess` ریشه دسترسی مستقیم به دایرکتوری‌های داخلی (`includes`, `controllers`, `sql`, `docs`, ...) و فایل‌های داده/لاگ شناخته‌شده (`bot.log`, `carbank.csv`, `sms_ir.txt`, `run_bot*`) را deny می‌کند. همچنان بهترین حالت production تنظیم docroot روی `public/` است.
- [x] **هیچ `.htaccess`‌ای وجود ندارد** — `.htaccess` ریشه اضافه شده و access مستقیم به internals را می‌بندد.

### ۱۵.۴ 🟢 پایین
- [ ] **تست‌ها عملاً smoke-test** — `tests/bootstrap.php` از MockPDO همیشه-موفق استفاده می‌کند، assertion‌ها ضعیف.
- [ ] **نبود state timeout در ماشین حالت** — `bot_controller.php:19-25` — اگر کاربر رها کند، state گیر می‌کند.
- [ ] **`migrate_models.php:17`** — `static $buffer` درون حلقه foreach (code smell).
- [x] **`payment_status` پس از لغو** — `refundVisitOnCancel()` پس از ثبت برگشت، `payment_status` مراجعه را به `unpaid` تغییر می‌دهد.
- [ ] **تکرار کد SMS** — `sendWelcomeSms` و `sendReadySms` در `sms.php` تقریباً عیناً تکرار شده‌اند.
- [ ] **تکرار منطق close_old_shifts** — در `api_close_old_shifts.php` و `admin/maintenance.php`.

### ۱۵.۵ توصیه‌های کلی
1. `.htaccess` ریشه اضافه شده است؛ برای production همچنان docroot را ترجیحاً روی `carwash/public/` تنظیم کنید.
2. لایه CSRF در `includes/auth.php` و `includes/header.php` اضافه شده است؛ فرم/فچ‌های جدید باید همین الگو را حفظ کنند.
3. در production envهای `CARWASH_DB_*` و `CARWASH_DEBUG=0` تنظیم شود.
4. برای endpointهای خواندن جزئیات (`visit_details.php`, `print_receipt.php`, `invoice_preview.php`) در صورت نیاز سیاست نقش/مالکیت سخت‌گیرانه‌تر اضافه کنید.

---

## ۱۶. نکات توسعه‌دهنده

### ۱۶.۱ افزودن سرویس جدید
1. درج در جدول `services` با `service_name`, `category`, `standard_duration_minutes`
2. درج قیمت‌ها در `service_pricing` برای هر `type_group` (یا فقط `passenger_domestic` + ضریب گروه)
3. سرویس به‌صورت خودکار در ربات (`tgGetActiveServices()` bot_controller.php:1122) و پذیرش نمایش داده می‌شود.

### ۱۶.۲ افزودن مدل خودرو
- از پنل ادمین یا `api_add_vehicle_model.php` (با `requireLogin`)
- یا مستقیماً در جدول `vehicle_models` با `name` و `type_group`
- اگر مدل هنگام `createCar()` در کاتالوگ نباشد، خودکار اضافه می‌شود (car_controller.php:50-53).

### ۱۶.۳ افزودن گروه خودرو
1. درج در `vehicle_type_groups` با `type_group` (کلید)، `title`, `price_multiplier`
2. (اختیاری) درج قیمت مستقیم در `service_pricing` برای گروه جدید — وگرنه از ضریب استفاده می‌شود.

### ۱۶.۴ تغییر قیمت‌گذاری
- **فعال‌سازی تیپ‌گذاری**: `UPDATE settings SET setting_value='group_and_tier' WHERE setting_key='pricing_mode'`
- **تغییر ضریب گروه**: `UPDATE vehicle_type_groups SET price_multiplier=X WHERE type_group='...'`
- **قیمت مستقیم**: درج/به‌روزرسانی در `service_pricing` با `valid_from` (تاریخ اعتبار)

### ۱۶.۵ افزودن دستور ربات
1. در `tgHandleMessage()` (bot_controller.php:359) یک `if` جدید اضافه کنید
2. تابع هندلر بسازید (مثلاً `tgHandleMyCommand()`)
3. (اختیاری) callback در `tgHandleCallbackQuery()` (bot_controller.php:655)
4. اگر ادمینی است، در بلوک `if (tgIsAdmin($chatId))` (bot_controller.php:451) اضافه کنید.

### ۱۶.۶ افزودن قالب پیام ربات
1. درج در `telegram_templates` با `template_key`, `title`, `body` (با `{{var}}`)
2. در `tgDefaultTemplates()` (telegram.php:406) پیش‌فرض اضافه کنید
3. با `tgRenderTemplate('key', $vars)` استفاده کنید.

### ۱۶.۷ اجرای تست‌ها
```bash
# از ریشه پروژه (۱۰۷ سناریو)
php tests/test_visit_controller.php
php tests/test_car_controller.php
php tests/test_customer_controller.php
php tests/test_settlement_controller.php
php tests/test_appointment_controller.php
php tests/test_hr_controllers.php
```
> توجه: تست‌ها از `MockPDO` در `tests/bootstrap.php` استفاده می‌کنند و فقط existence توابع را چک می‌کنند — نه رفتار واقعی DB. برای تست واقعی نیاز به PHPUnit + DB تست است.

### ۱۶.۸ نصب اولیه
1. اجرای `install.php` در مرورگر (یا `sql/schema.sql` در phpMyAdmin)
2. تنظیم `shop_name`, `num_lanes` در پنل → تنظیمات
3. (برای ربات) تنظیم `telegram_bot_token`, `telegram_enabled=1` در پنل → ربات تلگرام
4. (برای SMS) تنظیم `SMS_API_KEY` در `config.php` و `sms_enabled=1` در پنل
5. افزودن ادمین ربات: پنل → ربات تلگرام → ادمین‌ها → افزودن chat_id
6. اجرای poller: `run_bot.bat` (ویندوز) یا `run_bot.sh` (اندروید)

### ۱۶.۹ وابستگی‌های کلیدی بین کنترلرها
```
visit_controller.php
  ├── audit_controller.php (logAudit)
  ├── bot_controller.php (tgNotifyVisitStatus, tgNotifyAdminsPayment)
  ├── sms.php (sendWelcomeSms, sendReadySms)
  ├── jdf.php (تاریخ شمسی)
  └── settlement_controller.php (topUpWallet در refund)

bot_controller.php
  ├── telegram.php (کلاینت API)
  ├── plate_helper.php (نرمال‌سازی شماره)
  ├── car_controller.php (getCarById)
  ├── appointment_controller.php (createAppointment)
  └── settlement_controller.php (تنظیمات)
```

> توجه: `visit_controller.php` و `bot_controller.php` به‌طور دوتایی به هم require می‌شوند (Circular) — `bot_controller.php` در `visit_controller.php:6` و `visit_controller.php` در `bot_controller.php:1051` (با require شرطی). PHP این را با `require_once` مدیریت می‌کند.

---

## ۱۷. مشتریان چند خودرویی

پیش از این سامانه فقط «خودرو» می‌شناخت و یک مشتری با دو خودرو دو رکورد مستقل بود (کیف پول، وفاداری و سوابق هم تکه‌تکه می‌شد). اکنون لایه **مشتری** وجود دارد: چند خودرو می‌توانند به یک مشتری وصل باشند.

### ۱۷.۱ مدل داده
- جدول `customers` (schema.sql:117): `customer_id`، `full_name`، `phone_number` (**UNIQUE**، نرمال‌شده)، `notes`.
- جدول `customer_phones` (schema.sql:133): شماره‌های چندگانهٔ هر مشتری — `phone_number` یونیک در کل سامانه، `is_primary` (فقط یک شماره در هر مشتری)، `label`، FK ← `customers` با `ON DELETE CASCADE`. شمارهٔ `is_primary` همیشه با `customers.phone_number` یکی است (`setPrimaryCustomerPhone()` این آینه را نگه می‌دارد).
- `cars.customer_id` (schema.sql:163) ← FK به `customers` با `ON DELETE SET NULL` + ایندکس `idx_cars_customer`.
- `cars.owner_name` / `cars.phone_number` **حفظ شده‌اند** تا ربات تلگرام، کدهای تخفیف (`discount_targets`) و جستجوهای قدیمی بدون تغییر کار کنند؛ لینک واقعی از طریق `customer_id` است.
- تنظیم `settings.loyalty_scope` = `customer` | `car` (بخش ۱۳.۳).

### ۱۷.۲ قواعد اتصال
هویت مشتری از **تلفن نرمال‌شده** به‌دست می‌آید: `normalizeCustomerPhone()` (customer_controller.php:18) ارقام فارسی/عربی را انگلیسی می‌کند، جداکننده‌ها را حذف و `0098…`/`+98…`/`98…`/`9XXXXXXXXX` را به قالب `09XXXXXXXXX` می‌آورد.

تشخیص مشتری از روی یک شماره با `findCustomerByPhone()` انجام می‌شود: ابتدا در `customer_phones` جستجو می‌کند؛ اگر چیزی نیافت، به `customers.phone_number` سر می‌زند و در صورت تطبیق، همان شماره را در `customer_phones` بک‌فیل می‌کند (تنبل و idempotent).

| وضعیت | رفتار |
|-------|-------|
| خودرو با تلفنی که قبلاً ثبت شده | به همان مشتری وصل می‌شود (`findOrCreateCustomer()` ← `linkCarToCustomer()`) |
| خودرو با تلفن جدید | مشتری جدید ساخته می‌شود |
| تغییر تلفن هنگام ویرایش | `syncCarCustomer()` خودرو را به مشتریِ جدید منتقل یا جدا می‌کند |
| خودروی **بدون تلفن** | مشتری اختصاصیِ همان خودرو ساخته می‌شود (عمداً ادغام نمی‌شود تا دو نفر بدون تلفن با نام یکسان به هم نچسبند) |
| اتصال/جداسازی دستی | `assignCarToCustomer()` / `detachCarFromCustomer()` از پروفایل مشتری (`public/customer.php`) |
| **اتصال صریح** (تشخیص زنده در پذیرش) | فرم می‌تواند `customer_id` مستقیم بفرستد → `createCar($data, $customer_id)` / `updateCar()` با `data['customer_id']>0` → `linkCarToCustomer(..., $force_customer_id)`؛ تلفنِ فرم نادیده گرفته می‌شود و خودروی بدون تلفن، شمارهٔ اصلی مشتری را می‌گیرد |
| **عدم تطبیق** | مشتری جدید ساخته می‌شود (ادغام/پیشنهاد اجباری وجود ندارد) |

> ادغام خودکار دو مشتریِ بدون تلفن وجود ندارد؛ فقط جابه‌جایی دستی.

### ۱۷.۳ توابع شاخص — `controllers/customer_controller.php`
`normalizeCustomerPhone()` · `customersSchemaReady()` / `ensureCustomersSchema()` (ساخت جداول در نصب/مهاجرت) · `customerPhonesSchemaReady()` · `getCustomerById()` · `getCustomerPhones()` · `getCustomerPrimaryPhone()` · `addCustomerPhone()` · `removeCustomerPhone()` · `setPrimaryCustomerPhone()` · `findCustomerByPhone()` · `findOrCreateCustomer()` · `createCustomerRecord()` · `linkCarToCustomer()` (پارامتر اختیاری `$force_customer_id`) · `syncCarCustomer()` · `getCustomerIdForCar()` · `getCustomerCars()` · `getSiblingCars()` · `getCustomerStats()` · `getCustomerVisits()` · `searchCustomers()` / `countCustomers()` ( EXISTS روی `customer_phones`) · `getCustomersOverview()` · `detachCarFromCustomer()` / `assignCarToCustomer()` · `findCarsByPhoneInput()` · `backfillCarCustomers()` · `backfillCustomerPhones()` · `transferCustomerWallet()` (بخش ۶.۷).

### ۱۷.۴ صفحات و API
| صفحه | نقش |
|------|-----|
| `public/customers.php` | بانک مشتریان: جستجو با تلفن/نام/پلاک، شمارش خودروها، لینک پروفایل |
| `public/customer.php` | پروفایل مشتری: آمار، خودروها، مراجعات، پیشرفت وفاداری، انتقال کیف پول، اتصال/جداسازی خودرو + باکس «شماره‌های تماس» (افزودن/حذف/تعیین شمارهٔ اصلی) + فرم «افزودن خودروی جدید به این مشتری» (POSTهای `add_car` / `add_phone` / `remove_phone` / `primary_phone`) |
| `public/api_customer_lookup.php` | JSON: `phone` → تطبیق دقیق + نتایج شبیه، `q` → پیشنهاد نام؛ خروجی `{ok, exact, query, matches:[{customer_id, full_name, phone_number, phones[], car_count, plates[], visit_count}]}` |
| `public/api_customer_cars.php` | JSON: با `car_id` یا `phone`/`q` → اطلاعات مشتری + خودروها + وفاداری |
| `public/reception.php` | در تب «مراجعه» جستجوی تلفن، زیر فرم پنل «خودروهای هم‌مشتری»؛ در «ثبت سریع» هوینت `loadCustomerHint`؛ **تشخیص زندهٔ مشتری** روی هر چهار فرم (visit جدید، سریع، تب خودروها، مودال ویرایش) با `initCustomerLookup` (debounce 350ms، اتصال خودکار در تطبیق دقیق، انتخاب دستی در نام) و پاس `customer_id` به `save_car` / `create_visit` / `update_car` |
| `public/all_cars.php` | ستون «مالک/مشتری» با بج «N خودرو» و لینک پروفایل |
| `public/wallet.php` | پنل خودروهای دیگر همین مشتری + انتقال |
| `includes/header.php` | آیتم منوی «بانک مشتریان» |

### ۱۷.۵ مهاجرت دیتابیس‌های قدیمی
دو مسیر (هر دو idempotent):
1. اجرای دوباره `install.php` — جدول/ستون/ایندکس/FK را با `ADD ... IF NOT EXISTS` می‌سازد و مرحله «مشتریان (چند خودرویی)» بک‌فیل را اجرا می‌کند.
2. `php scripts/migrate_customers.php` (یا `sql/migration_customers.sql` از phpMyAdmin) — برای سیستم‌هایی که نمی‌خواهند نصب را دوباره اجرا کنند.

> نکته: `ADD CONSTRAINT IF NOT EXISTS` در MariaDB پشتیبانی نمی‌شود؛ `ensureCustomersSchema()` ابتدا از `information_schema.KEY_COLUMN_USAGE` بررسی و فقط در صورت نبود FK می‌سازد.

### ۱۷.۶ تست
`tests/test_customer_controller.php` — ۲۴ سناریو با MockPDO (نرمال‌سازی تلفن، اتصال، آمار، جستجو، انتقال/جداسازی، اعتبارسنجی انتقال کیف پول، idempotency بک‌فیل، دامنه وفاداری + **چرخهٔ چند-شماره‌ای**: افزودن/حذف، تعیین شمارهٔ اصلی و همگام‌سازی `customers.phone_number`، یکتایی شماره بین مشتریان، اتصال صریح با `customer_id`، idempotency بک‌فیل شماره‌ها):
```
php tests/test_customer_controller.php
```

---

---

## پیوست: خلاصه سریع توابع کلیدی

| تابع | فایل:خط | کاربرد |
|------|---------|--------|
| `createVisit()` | visit_controller.php:15 | ثبت مراجعه + قیمت + ETA + صف |
| `addVisitPayment()` | visit_controller.php:122 | پرداخت چندگانه + کسر کیف پول |
| `updateVisitStatus()` | visit_controller.php:189 | تغییر وضعیت + refund + اطلاع‌رسانی |
| `refundVisitOnCancel()` | visit_controller.php:237 | بازگشت وجه لغو |
| `getServicePrice()` | visit_controller.php:405 | موتور قیمت‌گذاری |
| `getTodayQueue()` | visit_controller.php:326 | صف امروز |
| `createCar()` | car_controller.php:27 | ثبت خودرو |
| `getVehicleModelByName()` | car_controller.php:178 | جستجوی مدل با نرمال‌سازی |
| `createAppointment()` | appointment_controller.php:5 | ساخت نوبت |
| `openShift()` / `closeShift()` | settlement_controller.php:11 / 20 | مدیریت شیفت |
| `createSettlement()` | settlement_controller.php:120 | تسویه روزانه |
| `topUpWallet()` / `deductWallet()` | settlement_controller.php:193 / 221 | کیف پول |
| `getSetting()` / `saveSettings()` | settlement_controller.php:273 / 292 | تنظیمات |
| `tgHandleUpdate()` | bot_controller.php:330 | دیسپچر ربات |
| `tgNotifyVisitStatus()` | bot_controller.php:1042 | اطلاع‌رسانی وضعیت به مشتری |
| `tgNotifyAdminsPayment()` | bot_controller.php:1681 | اطلاع‌رسانی پرداخت به مدیر |
| `tgGetAvailableSlots()` | bot_controller.php:1158 | اسلات‌های رزرو |
| `tgRenderTemplate()` | telegram.php:491 | رندر قالب پیام |
| `tgFlushOutbox()` | telegram.php:343 | ارسال پیام‌های معوق |
| `logAudit()` | audit_controller.php:4 | لاگ ممیزی |
| `isEligibleForFreeService()` | loyalty_controller.php:24 | وفاداری |
| `findOrCreateCustomer()` | customer_controller.php:191 | ساخت/یافتن مشتری از روی تلفن |
| `syncCarCustomer()` | customer_controller.php:240 | همگام‌سازی لینک خودرو↔مشتری هنگام ویرایش |
| `getCustomerStats()` | customer_controller.php:351 | آمار مشتری (تعداد خودرو، جمع کیف پول، مراجعات) |
| `transferCustomerWallet()` | customer_controller.php:644 | انتقال کیف پول بین خودروهای یک مشتری |
| `backfillCarCustomers()` | customer_controller.php:604 | بک‌فیل `customer_id` همه خودروها |

---

*این سند بر اساس نسخه فعلی کد نوشته شده. در صورت تغییر ساختار، این فایل را به‌روز کنید.*
