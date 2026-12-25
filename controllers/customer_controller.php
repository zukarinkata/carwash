<?php
require_once __DIR__ . '/../includes/db.php';

// ================================================================
// مشتری (Customers)
// هویت مشتری بر اساس شماره تلفن نرمال‌شده تعریف می‌شود؛ خودروها
// با ستون cars.customer_id به مشتری متصل می‌شوند.
// خودروهای بدون تلفن، هر کدام مشتری اختصاصی خودشان را می‌گیرند تا
// دو مشتری ناشناس اشتباهی ادغام نشوند.
// ================================================================

/**
 * نرمال‌سازی شماره تلفن:
 *  - ارقام فارسی/عربی به انگلیسی
 *  - حذف فاصله، خط تیره، پرانتز و + اضافه
 *  - تبدیل 0098xxxxxxxxx / 98xxxxxxxxx / 9xxxxxxxxx به فرمت 09xxxxxxxxx
 */
function normalizeCustomerPhone(mixed $phone): string {
    $phone = trim((string)($phone ?? ''));
    if ($phone === '') return '';

    $fa = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    $ar = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
    $en = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
    $phone = str_replace($fa, $en, $phone);
    $phone = str_replace($ar, $en, $phone);

    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if ($digits === '') return '';

    if (preg_match('/^0098(\d{10})$/', $digits, $m)) {
        $digits = '0' . $m[1];
    } elseif (preg_match('/^98(\d{10})$/', $digits, $m)) {
        $digits = '0' . $m[1];
    } elseif (preg_match('/^9\d{9}$/', $digits)) {
        $digits = '0' . $digits;
    }

    return $digits;
}

/**
 * بررسی آماده بودن ساختار مشتری (جدول customers و ستون cars.customer_id).
 * در صورت نبود، به‌صورت امن و تکرارپذیر ساخته می‌شود (مهاجرت خودکار).
 */
function customersSchemaReady(): bool {
    static $ready = null;
    if ($ready !== null) return $ready;

    global $pdo;
    try {
        $stmt = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cars' AND COLUMN_NAME = 'customer_id'");
        $hasColumn = ((int)$stmt->fetchColumn()) > 0;
        if ($hasColumn) {
            $ready = true;
            return $ready;
        }
        ensureCustomersSchema($pdo);
        $stmt = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cars' AND COLUMN_NAME = 'customer_id'");
        $ready = ((int)$stmt->fetchColumn()) > 0;
    } catch (Throwable $e) {
        error_log('customers schema check failed: ' . $e->getMessage());
        $ready = false;
    }
    return $ready;
}

/**
 * ساخت جدول customers و ستون‌های وابسته (تکرارپذیر و بدون خطا در صورت وجود)
 */
function ensureCustomersSchema(?PDO $pdo = null): void {
    if (!$pdo instanceof PDO) {
        $pdo = $GLOBALS['pdo'] ?? null;
    }
    if (!$pdo instanceof PDO) return;

    $statements = [
        "CREATE TABLE IF NOT EXISTS `customers` (
            `customer_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `full_name` VARCHAR(100) DEFAULT NULL,
            `phone_number` VARCHAR(20) DEFAULT NULL,
            `notes` TEXT DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_customers_phone` (`phone_number`),
            INDEX `idx_customers_name` (`full_name`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "ALTER TABLE `cars` ADD COLUMN IF NOT EXISTS `customer_id` INT UNSIGNED DEFAULT NULL AFTER `phone_number`",
        "ALTER TABLE `cars` ADD INDEX IF NOT EXISTS `idx_cars_customer` (`customer_id`)",
        "CREATE TABLE IF NOT EXISTS `customer_phones` (
            `phone_id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `customer_id` INT UNSIGNED NOT NULL,
            `phone_number` VARCHAR(20) NOT NULL,
            `label` VARCHAR(30) DEFAULT NULL,
            `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_customer_phones_number` (`phone_number`),
            INDEX `idx_customer_phones_customer` (`customer_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`, `setting_group`, `description`)
            VALUES ('loyalty_scope', 'customer', 'loyalty', 'شمارش وفاداری: customer=کل خودروهای مشتری، car=هر خودرو جداگانه')",
    ];

    foreach ($statements as $sql) {
        try {
            $pdo->exec($sql);
        } catch (Throwable $e) {
            // اگر اندیکس/داده از قبل وجود داشته باشد خطا نادیده گرفته می‌شود
            if (!preg_match('/duplicate|already exists|check that column/i', $e->getMessage())) {
                error_log('ensureCustomersSchema: ' . $e->getMessage());
            }
        }
    }

    // کلید خارجی: ADD CONSTRAINT IF NOT EXISTS در MariaDB پشتیبانی نمی‌شود؛
    // بنابراین اول بررسی و سپس در صورت نبود اضافه می‌شود.
    // (نام خودکار cars_ibfk_x هم معتبر است؛ پس جستجو بر اساس ستون است)
    $foreignKeys = [
        ['cars', 'customer_id', 'customers'],
        ['customer_phones', 'customer_id', 'customers'],
    ];
    foreach ($foreignKeys as [$table, $column, $refTable]) {
        try {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
                             WHERE TABLE_SCHEMA = DATABASE()
                               AND TABLE_NAME = ?
                               AND COLUMN_NAME = ?
                               AND REFERENCED_TABLE_NAME = ?");
            $stmt->execute([$table, $column, $refTable]);
            if (((int)$stmt->fetchColumn()) === 0) {
                $constraint = 'fk_' . $table . '_' . str_replace('_id', '', $column);
                $onDelete = ($table === 'customer_phones') ? 'CASCADE' : 'SET NULL';
                $pdo->exec("ALTER TABLE `{$table}` ADD CONSTRAINT `{$constraint}`
                        FOREIGN KEY (`{$column}`) REFERENCES `{$refTable}`(`{$column}`) ON DELETE {$onDelete}");
            }
        } catch (Throwable $e) {
            if (!preg_match('/duplicate|already exists/i', $e->getMessage())) {
                error_log('ensureCustomersSchema (fk): ' . $e->getMessage());
            }
        }
    }
}

/**
 * بررسی آماده بودن جدول چند-شماره‌ای مشتریان (customer_phones)
 */
function customerPhonesSchemaReady(): bool {
    static $ready = null;
    if ($ready !== null) return $ready;

    global $pdo;
    try {
        $stmt = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_phones'");
        $hasTable = ((int)$stmt->fetchColumn()) > 0;
        if (!$hasTable) {
            ensureCustomersSchema($pdo);
            $stmt = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES
                                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_phones'");
            $hasTable = ((int)$stmt->fetchColumn()) > 0;
        }
        $ready = $hasTable;
    } catch (Throwable $e) {
        error_log('customer_phones schema check failed: ' . $e->getMessage());
        $ready = false;
    }
    return $ready;
}

/**
 * همه شماره‌های تماس یک مشتری (شماره اول)
 */
function getCustomerPhones(int $customer_id): array {
    global $pdo;
    if ($customer_id <= 0 || !customerPhonesSchemaReady()) return [];

    $stmt = $pdo->prepare('SELECT * FROM customer_phones WHERE customer_id = ? ORDER BY is_primary DESC, phone_id ASC');
    $stmt->execute([$customer_id]);
    $rows = $stmt->fetchAll();
    return is_array($rows) ? $rows : [];
}

/**
 * شماره اصلی یک مشتری (نرمال‌شده)
 */
function getCustomerPrimaryPhone(int $customer_id): string {
    $phones = getCustomerPhones($customer_id);
    foreach ($phones as $p) {
        if (!empty($p['is_primary'])) return normalizeCustomerPhone($p['phone_number'] ?? '');
    }
    foreach ($phones as $p) {
        $norm = normalizeCustomerPhone($p['phone_number'] ?? '');
        if ($norm !== '') return $norm;
    }
    return '';
}

/**
 * افزودن شماره تلفن به مشتری (بدون دست‌زدن به شماره‌های مشتریان دیگر)
 * شماره اصلی = customers.phone_number (همگام‌سازی می‌شود)
 * @return bool آیا شماره ثبت/تأیید شد
 */
function addCustomerPhone(int $customer_id, mixed $phone, ?string $label = null, bool $makePrimary = false): bool {
    global $pdo;
    $norm = normalizeCustomerPhone($phone);
    if ($customer_id <= 0 || $norm === '' || !customerPhonesSchemaReady()) return false;
    if (!getCustomerById($customer_id)) return false;

    $label = trim((string)($label ?? ''));
    $label = $label !== '' ? mb_substr($label, 0, 30) : null;

    // شماره متعلق به مشتری دیگری است؟ (یکتایی شماره در سراسر سامانه)
    $stmt = $pdo->prepare('SELECT phone_id, customer_id, label FROM customer_phones WHERE phone_number = ?');
    $stmt->execute([$norm]);
    $owner = $stmt->fetch();
    if ($owner && (int)$owner['customer_id'] !== $customer_id) return false;

    // مشتری باید شماره اصلی‌اش را بدانیم تا تصمیم بگیریم این شماره اصلی است یا فرعی
    $stmt = $pdo->prepare('SELECT phone_number FROM customers WHERE customer_id = ?');
    $stmt->execute([$customer_id]);
    $customer = $stmt->fetch();
    if (!$customer) return false;
    $custNorm = normalizeCustomerPhone($customer['phone_number'] ?? '');

    $isPrimary = $makePrimary || $custNorm === '' || $custNorm === $norm;

    if ($owner) {
        // شماره قبلاً برای همین مشتری ثبت شده
        if ($isPrimary) return setPrimaryCustomerPhone($customer_id, (int)$owner['phone_id']);
        if ($label !== null && empty($owner['label'])) {
            $pdo->prepare('UPDATE customer_phones SET label = ? WHERE phone_id = ?')
                ->execute([$label, $owner['phone_id']]);
        }
        return true;
    }

    try {
        $stmt = $pdo->prepare('INSERT INTO customer_phones (customer_id, phone_number, label, is_primary)
                               VALUES (?, ?, ?, ?)');
        $stmt->execute([$customer_id, $norm, $label, $isPrimary ? 1 : 0]);
    } catch (PDOException $e) {
        // ثبت هم‌زمانِ تکراری: فقط اگر همین مشتری صاحب شماره است بی‌خطا ادامه بده
        $stmt = $pdo->prepare('SELECT customer_id FROM customer_phones WHERE phone_number = ?');
        $stmt->execute([$norm]);
        $row = $stmt->fetch();
        if (!$row || (int)$row['customer_id'] !== $customer_id) return false;
    }

    if ($isPrimary) {
        $pdo->prepare('UPDATE customer_phones SET is_primary = 0 WHERE customer_id = ? AND phone_number <> ?')
            ->execute([$customer_id, $norm]);
        $pdo->prepare('UPDATE customers SET phone_number = ? WHERE customer_id = ?')
            ->execute([$norm, $customer_id]);
    }
    return true;
}

/**
 * حذف یک شماره از مشتری (شماره اصلی با یک شماره دیگر جایگزین می‌شود)
 */
function removeCustomerPhone(int $customer_id, int $phone_id): bool {
    global $pdo;
    if ($customer_id <= 0 || $phone_id <= 0 || !customerPhonesSchemaReady()) return false;

    $stmt = $pdo->prepare('SELECT * FROM customer_phones WHERE phone_id = ? AND customer_id = ?');
    $stmt->execute([$phone_id, $customer_id]);
    $row = $stmt->fetch();
    if (!$row) return false;

    try {
        $stmt = $pdo->prepare('DELETE FROM customer_phones WHERE phone_id = ? AND customer_id = ?');
        $stmt->execute([$phone_id, $customer_id]);
    } catch (PDOException $e) {
        error_log('removeCustomerPhone: ' . $e->getMessage());
        return false;
    }

    // بازگردانی شماره اصلی و همگام‌سازی customers.phone_number
    $stmt = $pdo->prepare('SELECT * FROM customer_phones WHERE customer_id = ? ORDER BY is_primary DESC, phone_id ASC');
    $stmt->execute([$customer_id]);
    $remaining = $stmt->fetchAll();

    if (empty($remaining)) {
        $pdo->prepare('UPDATE customers SET phone_number = NULL WHERE customer_id = ?')->execute([$customer_id]);
        return true;
    }
    if (empty($row['is_primary'])) return true;

    $newPrimary = $remaining[0];
    setPrimaryCustomerPhone($customer_id, (int)$newPrimary['phone_id']);
    return true;
}

/**
 * تعیین شماره اصلی مشتری (در customers.phone_number هم انعکاس می‌یابد)
 */
function setPrimaryCustomerPhone(int $customer_id, int $phone_id): bool {
    global $pdo;
    if ($customer_id <= 0 || $phone_id <= 0 || !customerPhonesSchemaReady()) return false;

    $stmt = $pdo->prepare('SELECT phone_number FROM customer_phones WHERE phone_id = ? AND customer_id = ?');
    $stmt->execute([$phone_id, $customer_id]);
    $row = $stmt->fetch();
    if (!$row) return false;

    $norm = normalizeCustomerPhone($row['phone_number'] ?? '');
    if ($norm === '') return false;

    try {
        $pdo->prepare('UPDATE customer_phones SET is_primary = 0 WHERE customer_id = ?')->execute([$customer_id]);
        $pdo->prepare('UPDATE customer_phones SET is_primary = 1 WHERE phone_id = ? AND customer_id = ?')
            ->execute([$phone_id, $customer_id]);
        $pdo->prepare('UPDATE customers SET phone_number = ? WHERE customer_id = ?')->execute([$norm, $customer_id]);
    } catch (PDOException $e) {
        error_log('setPrimaryCustomerPhone: ' . $e->getMessage());
        return false;
    }
    return true;
}

/**
 * دریافت مشتری با شناسه
 */
function getCustomerById(int $customer_id): ?array {
    global $pdo;
    if ($customer_id <= 0 || !customersSchemaReady()) return null;
    $stmt = $pdo->prepare('SELECT * FROM customers WHERE customer_id = ?');
    $stmt->execute([$customer_id]);
    $row = $stmt->fetch();
    return ($row && isset($row['customer_id'])) ? $row : null;
}

/**
 * جستجوی مشتری با شماره تلفن (نرمال‌شده)
 * اول در شماره‌های چندگانه (customer_phones) و سپس در شماره اصلی جستجو می‌شود؛
 * شماره‌های قدیمی هنگام تطبیق، تنبل به جدول شماره‌ها منتقل می‌شوند.
 */
function findCustomerByPhone(mixed $phone): ?array {
    global $pdo;
    $norm = normalizeCustomerPhone($phone);
    if ($norm === '' || !customersSchemaReady()) return null;

    if (customerPhonesSchemaReady()) {
        $stmt = $pdo->prepare('SELECT cu.* FROM customers cu
                               JOIN customer_phones cp ON cp.customer_id = cu.customer_id
                               WHERE cp.phone_number = ? LIMIT 1');
        $stmt->execute([$norm]);
        $row = $stmt->fetch();
        if ($row && isset($row['customer_id'])) return $row;
    }

    $stmt = $pdo->prepare('SELECT * FROM customers WHERE phone_number = ?');
    $stmt->execute([$norm]);
    $row = $stmt->fetch();
    if (!$row || !isset($row['customer_id'])) return null;

    if (customerPhonesSchemaReady()) {
        try {
            addCustomerPhone((int)$row['customer_id'], $norm, null, true);
        } catch (Throwable $e) {
            error_log('findCustomerByPhone (backfill): ' . $e->getMessage());
        }
    }
    return $row;
}

/**
 * ساخت رکورد مشتری جدید
 */
function createCustomerRecord(?string $phone, ?string $name): ?int {
    global $pdo;
    if (!customersSchemaReady()) return null;

    $norm = normalizeCustomerPhone($phone);
    $name = trim((string)($name ?? ''));

    if ($norm !== '') {
        $existing = findCustomerByPhone($norm);
        if ($existing) {
            if ($name !== '' && empty($existing['full_name'])) {
                $upd = $pdo->prepare('UPDATE customers SET full_name = ? WHERE customer_id = ?');
                $upd->execute([$name, $existing['customer_id']]);
            }
            return (int)$existing['customer_id'];
        }
    }

    try {
        $stmt = $pdo->prepare('INSERT INTO customers (full_name, phone_number) VALUES (?, ?)');
        $stmt->execute([$name !== '' ? $name : null, $norm !== '' ? $norm : null]);
        $newId = (int)$pdo->lastInsertId();
        if ($norm !== '' && $newId > 0) {
            try {
                addCustomerPhone($newId, $norm, 'شماره اصلی', true);
            } catch (Throwable $e) {
                error_log('createCustomerRecord (phones): ' . $e->getMessage());
            }
        }
        return $newId;
    } catch (PDOException $e) {
        // ثبت هم‌زمان تکراری تلفن — همان مشتری قبلی برگردانده شود
        if ($norm !== '') {
            $existing = findCustomerByPhone($norm);
            if ($existing) return (int)$existing['customer_id'];
        }
        error_log('createCustomerRecord: ' . $e->getMessage());
        return null;
    }
}

/**
 * پیدا کردن یا ساخت مشتری بر اساس تلفن/نام
 */
function findOrCreateCustomer(?string $phone, ?string $name): ?int {
    $norm = normalizeCustomerPhone($phone);
    if ($norm !== '') {
        $existing = findCustomerByPhone($norm);
        if ($existing) {
            $name = trim((string)($name ?? ''));
            if ($name !== '' && empty($existing['full_name'])) {
                global $pdo;
                $upd = $pdo->prepare('UPDATE customers SET full_name = ? WHERE customer_id = ?');
                $upd->execute([$name, $existing['customer_id']]);
            }
            return (int)$existing['customer_id'];
        }
    }
    return createCustomerRecord($phone, $name);
}

/**
 * اتصال یک خودرو به مشتری (بر اساس تلفن یا در نبود تلفن، مشتری اختصاصی)
 * اگر $force_customer_id داده شود، اتصال صریح انجام می‌شود (مثلاً از پروفایل مشتری
 * یا بعد از تشخیص زندهٔ مشتری قدیمی توسط اپراتور) و از ساخت پروفایل تکراری جلوگیری می‌شود.
 */
function linkCarToCustomer(int $car_id, ?string $phone, ?string $owner_name, ?int $force_customer_id = null): ?int {
    global $pdo;
    if ($car_id <= 0 || !customersSchemaReady()) return null;

    $customer_id = 0;
    if ($force_customer_id !== null && $force_customer_id > 0 && getCustomerById($force_customer_id)) {
        $customer_id = $force_customer_id;
    } else {
        $found = findOrCreateCustomer($phone, $owner_name);
        $customer_id = $found ? (int)$found : 0;
    }
    if ($customer_id <= 0) return null;

    $stmt = $pdo->prepare('UPDATE cars SET customer_id = ? WHERE car_id = ?');
    $stmt->execute([$customer_id, $car_id]);

    $norm = normalizeCustomerPhone($phone);
    if ($norm !== '') {
        // شماره خودرو در شماره‌های مشتری ثبت می‌شود (اگر متعلق به مشتری دیگری نباشد)
        try {
            addCustomerPhone($customer_id, $norm);
        } catch (Throwable $e) {
            error_log('linkCarToCustomer (phone): ' . $e->getMessage());
        }
    } elseif ($force_customer_id !== null && $force_customer_id > 0) {
        // اتصال صریح از پروفایل: خودروی بدون تلفن، شماره اصلی مشتری را می‌گیرد
        $primary = getCustomerPrimaryPhone($customer_id);
        if ($primary !== '') {
            $pdo->prepare('UPDATE cars SET phone_number = ? WHERE car_id = ? AND (phone_number IS NULL OR phone_number = "")')
                ->execute([$primary, $car_id]);
        }
    }

    // اگر نام مشتری خالی بود، از مالک خودرو پر شود
    $name = trim((string)($owner_name ?? ''));
    if ($name !== '') {
        $stmt = $pdo->prepare('SELECT full_name FROM customers WHERE customer_id = ?');
        $stmt->execute([$customer_id]);
        $current = $stmt->fetchColumn();
        if ($current === false || $current === null || trim((string)$current) === '') {
            $pdo->prepare('UPDATE customers SET full_name = ? WHERE customer_id = ?')
                ->execute([$name, $customer_id]);
        }
    }

    return $customer_id;
}

/**
 * همگام‌سازی مشتری خودرو بعد از ویرایش (تغییر تلفن/مالک)
 * وقتی تلفن عوض شود، خودرو به مشتریِ همان شماره منتقل می‌شود.
 */
function syncCarCustomer(int $car_id, ?string $phone, ?string $owner_name): ?int {
    global $pdo;
    if ($car_id <= 0 || !customersSchemaReady()) return null;

    $stmt = $pdo->prepare('SELECT customer_id, owner_name FROM cars WHERE car_id = ?');
    $stmt->execute([$car_id]);
    $car = $stmt->fetch();
    if (!$car || !isset($car['customer_id'])) return null;

    $newNorm = normalizeCustomerPhone($phone);
    $customer_id = isset($car['customer_id']) ? (int)$car['customer_id'] : 0;

    if ($customer_id > 0) {
        $customer = getCustomerById($customer_id);
        if ($customer) {
            // شماره‌های شناخته‌شدهٔ مشتری (شماره اصلی + شماره‌های چندگانه)
            $known = [normalizeCustomerPhone($customer['phone_number'] ?? '')];
            foreach (getCustomerPhones($customer_id) as $p) {
                $known[] = normalizeCustomerPhone($p['phone_number'] ?? '');
            }
            $known = array_values(array_unique(array_filter($known)));

            if ($newNorm !== '' && in_array($newNorm, $known, true)) {
                // تلفن متعلق به همین مشتری است؛ فقط نام خالی پر می‌شود
                $name = trim((string)($owner_name ?? ''));
                if ($name !== '' && empty($customer['full_name'])) {
                    $pdo->prepare('UPDATE customers SET full_name = ? WHERE customer_id = ?')
                        ->execute([$name, $customer_id]);
                }
                return $customer_id;
            }
            if ($newNorm === '' && empty($known)) {
                // مشتری اختصاصی همین خودرو (بدون تلفن) باقی می‌ماند
                $name = trim((string)($owner_name ?? ''));
                if ($name !== '' && empty($customer['full_name'])) {
                    $pdo->prepare('UPDATE customers SET full_name = ? WHERE customer_id = ?')
                        ->execute([$name, $customer_id]);
                }
                return $customer_id;
            }
        }
    }

    return linkCarToCustomer($car_id, $phone, $owner_name);
}

/**
 * شناسه مشتریِ یک خودرو (در صورت نبود لینک، خودکار برطرف می‌شود)
 */
function getCustomerIdForCar(int $car_id): ?int {
    global $pdo;
    if ($car_id <= 0 || !customersSchemaReady()) return null;

    $stmt = $pdo->prepare('SELECT customer_id FROM cars WHERE car_id = ?');
    $stmt->execute([$car_id]);
    $row = $stmt->fetch();
    if (!$row) return null;

    if (array_key_exists('customer_id', $row) && $row['customer_id'] !== null) {
        return (int)$row['customer_id'];
    }

    // خودروی قدیمی بدون لینک → لینک خودکار
    $stmt = $pdo->prepare('SELECT owner_name, phone_number FROM cars WHERE car_id = ?');
    $stmt->execute([$car_id]);
    $car = $stmt->fetch();
    if (!$car) return null;
    return linkCarToCustomer($car_id, $car['phone_number'] ?? '', $car['owner_name'] ?? '');
}

/**
 * همه خودروهای یک مشتری
 */
function getCustomerCars(int $customer_id): array {
    global $pdo;
    if ($customer_id <= 0 || !customersSchemaReady()) return [];

    $sql = 'SELECT c.*, t.name AS tier_name,
                   (SELECT COUNT(*) FROM car_visits v WHERE v.car_id = c.car_id) AS visit_count,
                   (SELECT MAX(v.visit_date) FROM car_visits v WHERE v.car_id = c.car_id) AS last_visit
            FROM cars c
            LEFT JOIN tiers t ON c.tier_id = t.tier_id
            WHERE c.customer_id = ?
            ORDER BY c.registration_date DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$customer_id]);
    $rows = $stmt->fetchAll();
    return is_array($rows) ? $rows : [];
}

/**
 * خودروهای هم‌مشتریِ یک خودرو (به‌جز خودروی جاری)
 */
function getSiblingCars(int $car_id): array {
    global $pdo;
    if ($car_id <= 0 || !customersSchemaReady()) return [];

    $customer_id = getCustomerIdForCar($car_id);
    if (!$customer_id) return [];

    $cars = getCustomerCars($customer_id);
    return array_values(array_filter($cars, function ($c) use ($car_id) {
        return (int)$c['car_id'] !== $car_id;
    }));
}

/**
 * تعداد کل خودروهای یک خودرو (شامل خودش)
 */
function countCarsOfCar(int $car_id): int {
    if (!customersSchemaReady()) return 1;
    return count(getSiblingCars($car_id)) + 1;
}

/**
 * آمار یک مشتری: تعداد خودرو، جمع کیف پول، مراجعات، وفاداری
 */
function getCustomerStats(int $customer_id): array {
    global $pdo;
    $stats = [
        'car_count' => 0,
        'total_wallet' => 0,
        'visit_count' => 0,
        'paid_visits' => 0,
        'last_visit' => null,
        'total_spent' => 0,
    ];
    if ($customer_id <= 0 || !customersSchemaReady()) return $stats;

    $stmt = $pdo->prepare('SELECT COUNT(*) AS car_count, COALESCE(SUM(wallet_balance), 0) AS total_wallet
                           FROM cars WHERE customer_id = ?');
    $stmt->execute([$customer_id]);
    $row = $stmt->fetch();
    if ($row && isset($row['car_count'])) {
        $stats['car_count'] = (int)$row['car_count'];
        $stats['total_wallet'] = (int)($row['total_wallet'] ?? 0);
    }

    $sql = 'SELECT COUNT(*) AS visit_count,
                   SUM(CASE WHEN v.status IN ("delivered","ready") AND v.payment_status = "paid" THEN 1 ELSE 0 END) AS paid_visits,
                   MAX(v.visit_date) AS last_visit,
                   COALESCE(SUM(v.total_cost), 0) AS total_spent
            FROM car_visits v
            JOIN cars c ON v.car_id = c.car_id
            WHERE c.customer_id = ?';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$customer_id]);
    $row = $stmt->fetch();
    if ($row && isset($row['visit_count'])) {
        $stats['visit_count'] = (int)$row['visit_count'];
        $stats['paid_visits'] = (int)($row['paid_visits'] ?? 0);
        $stats['last_visit'] = $row['last_visit'] ?? null;
        $stats['total_spent'] = (int)($row['total_spent'] ?? 0);
    }

    return $stats;
}

/**
 * تاریخچه مراجعات همه خودروهای یک مشتری
 */
function getCustomerVisits(int $customer_id, int $limit = 50): array {
    global $pdo;
    require_once __DIR__ . '/../includes/jdf.php';
    if ($customer_id <= 0 || !customersSchemaReady()) return [];

    $limit = max(1, min(200, $limit));
    $sql = "SELECT v.*, c.plate_number, c.model,
                   (SELECT GROUP_CONCAT(s.service_name SEPARATOR ' + ')
                    FROM visit_services vs JOIN services s ON vs.service_id = s.service_id
                    WHERE vs.visit_id = v.visit_id) AS services_list
            FROM car_visits v
            JOIN cars c ON v.car_id = c.car_id
            WHERE c.customer_id = ?
            ORDER BY v.visit_date DESC
            LIMIT $limit";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$customer_id]);
    $visits = $stmt->fetchAll();
    if (!is_array($visits)) return [];
    foreach ($visits as &$v) {
        $v['visit_date_shamsi'] = jdate('Y/m/d H:i', strtotime($v['visit_date']));
    }
    return $visits;
}

/**
 * جستجوی مشتریان بر اساس نام، تلفن یا پلاک خودرو
 */
function searchCustomers(string $q, int $limit = 50, int $offset = 0): array {
    global $pdo;
    if (!customersSchemaReady()) return [];

    $q = trim($q);
    $limit = max(1, min(200, $limit));
    $offset = max(0, $offset);
    $norm = normalizeCustomerPhone($q);

    $where = '';
    $params = [];
    if ($q !== '') {
        $like = '%' . $q . '%';
        $conds = ['cu.full_name LIKE ?', 'cu.phone_number LIKE ?'];
        $params = [$like, $like];
        if ($norm !== '') {
            $conds[] = 'cu.phone_number = ?';
            $conds[] = 'cu.phone_number LIKE ?';
            $params[] = $norm;
            $params[] = '%' . $norm . '%';
        }
        $conds[] = 'EXISTS (SELECT 1 FROM cars x WHERE x.customer_id = cu.customer_id AND x.plate_number LIKE ?)';
        $params[] = $like;
        if (customerPhonesSchemaReady()) {
            // جستجو در شماره‌های فرعی مشتری هم
            $conds[] = 'EXISTS (SELECT 1 FROM customer_phones cp WHERE cp.customer_id = cu.customer_id AND cp.phone_number LIKE ?)';
            $params[] = $norm !== '' ? '%' . $norm . '%' : $like;
        }
        $where = 'WHERE (' . implode(' OR ', $conds) . ')';
    }

    $sql = "SELECT cu.*,
                   (SELECT COUNT(*) FROM cars x WHERE x.customer_id = cu.customer_id) AS car_count,
                   (SELECT COALESCE(SUM(x.wallet_balance), 0) FROM cars x WHERE x.customer_id = cu.customer_id) AS total_wallet
            FROM customers cu
            $where
            ORDER BY cu.updated_at DESC, cu.customer_id DESC
            LIMIT $limit OFFSET $offset";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    return is_array($rows) ? $rows : [];
}

/**
 * تعداد کل مشتریان (برای صفحه‌بندی)
 */
function countCustomers(string $q = ''): int {
    global $pdo;
    if (!customersSchemaReady()) return 0;

    $q = trim($q);
    if ($q === '') {
        $stmt = $pdo->query('SELECT COUNT(*) FROM customers');
        return (int)($stmt->fetchColumn() ?: 0);
    }

    $norm = normalizeCustomerPhone($q);
    $like = '%' . $q . '%';

    $conds = ['cu.full_name LIKE ?', 'cu.phone_number LIKE ?'];
    $params = [$like, $like];
    if ($norm !== '') {
        $conds[] = 'cu.phone_number = ?';
        $conds[] = 'cu.phone_number LIKE ?';
        $params[] = $norm;
        $params[] = '%' . $norm . '%';
    }
    $conds[] = 'EXISTS (SELECT 1 FROM cars x WHERE x.customer_id = cu.customer_id AND x.plate_number LIKE ?)';
    $params[] = $like;
    if (customerPhonesSchemaReady()) {
        $conds[] = 'EXISTS (SELECT 1 FROM customer_phones cp WHERE cp.customer_id = cu.customer_id AND cp.phone_number LIKE ?)';
        $params[] = $norm !== '' ? '%' . $norm . '%' : $like;
    }

    $sql = 'SELECT COUNT(*) FROM customers cu WHERE (' . implode(' OR ', $conds) . ')';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)($stmt->fetchColumn() ?: 0);
}

/**
 * جزئیات نمایشی چند مشتری در یک پرس‌وجو (برای لیست‌ها؛ جلوگیری از N+1)
 * خروجی: [customer_id => ['plates' => [...], 'cars' => [...], 'visit_count' => int, 'last_visit' => string|null]]
 * هر ورودیِ cars: ['car_id', 'plate_number', 'model', 'color', 'type_group']
 */
function getCustomersOverview(array $customer_ids): array {
    global $pdo;
    $overview = [];
    $ids = array_values(array_unique(array_filter(array_map('intval', $customer_ids), fn($v) => $v > 0)));
    if (empty($ids) || !customersSchemaReady()) return $overview;

    foreach ($ids as $id) {
        $overview[$id] = ['plates' => [], 'cars' => [], 'visit_count' => 0, 'last_visit' => null];
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    try {
        $stmt = $pdo->prepare("SELECT car_id, customer_id, plate_number, model, color, type_group
                               FROM cars WHERE customer_id IN ($placeholders) ORDER BY car_id");
        $stmt->execute($ids);
        foreach ($stmt->fetchAll() as $row) {
            $cid = (int)$row['customer_id'];
            if (!isset($overview[$cid])) continue;
            $overview[$cid]['plates'][] = $row['plate_number'];
            $overview[$cid]['cars'][] = [
                'car_id'       => (int)$row['car_id'],
                'plate_number' => (string)$row['plate_number'],
                'model'        => (string)($row['model'] ?? ''),
                'color'        => (string)($row['color'] ?? ''),
                'type_group'   => (string)($row['type_group'] ?? ''),
            ];
        }

        $sql = "SELECT c.customer_id AS customer_id, COUNT(v.visit_id) AS visit_count, MAX(v.visit_date) AS last_visit
                FROM cars c
                LEFT JOIN car_visits v ON v.car_id = c.car_id
                WHERE c.customer_id IN ($placeholders)
                GROUP BY c.customer_id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($ids);
        foreach ($stmt->fetchAll() as $row) {
            $cid = (int)$row['customer_id'];
            if (isset($overview[$cid])) {
                $overview[$cid]['visit_count'] = (int)($row['visit_count'] ?? 0);
                $overview[$cid]['last_visit'] = $row['last_visit'] ?? null;
            }
        }
    } catch (Throwable $e) {
        error_log('getCustomersOverview: ' . $e->getMessage());
    }

    return $overview;
}

/**
 * جداسازی یک خودرو از مشتری (ساخت مشتری اختصاصی برای آن خودرو)
 */
function detachCarFromCustomer(int $car_id): ?int {
    global $pdo;
    if ($car_id <= 0 || !customersSchemaReady()) return null;

    $stmt = $pdo->prepare('SELECT owner_name FROM cars WHERE car_id = ?');
    $stmt->execute([$car_id]);
    $car = $stmt->fetch();
    if (!$car) return null;

    $newCustomerId = createCustomerRecord(null, $car['owner_name'] ?? '');
    if (!$newCustomerId) return null;

    $pdo->prepare('UPDATE cars SET customer_id = ? WHERE car_id = ?')
        ->execute([$newCustomerId, $car_id]);
    return $newCustomerId;
}

/**
 * اتصال دستی یک خودرو به مشتری (برای خودروهای بدون تلفن یا اصلاح اشتباه)
 */
function assignCarToCustomer(int $car_id, int $customer_id): bool {
    global $pdo;
    if ($car_id <= 0 || $customer_id <= 0 || !customersSchemaReady()) return false;
    if (!getCustomerById($customer_id)) return false;

    $stmt = $pdo->prepare('UPDATE cars SET customer_id = ? WHERE car_id = ?');
    $stmt->execute([$customer_id, $car_id]);
    return true;
}

/**
 * خودروهای مرتبط با یک شماره تلفن (شامل نرمال‌سازی نسخه‌های قدیمی)
 * برای جستجوی سریع اپراتور: مشتری می‌گوید «شماره‌ام ۰۹۱۲… است»
 */
function findCarsByPhoneInput(mixed $phone): array {
    global $pdo;
    $norm = normalizeCustomerPhone($phone);
    if ($norm === '') return [];

    // اولویت با لینک مشتری
    $customer = findCustomerByPhone($norm);
    if ($customer) {
        $cars = getCustomerCars((int)$customer['customer_id']);
        if (!empty($cars)) return $cars;
    }

    // جستجو در خودروهای قدیمی (نرمال‌سازی در PHP؛ داده‌ها خام هستند)
    try {
        $rows = $pdo->query('SELECT * FROM cars WHERE phone_number IS NOT NULL AND phone_number <> ""')->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
    if (!is_array($rows)) return [];

    $matched = [];
    foreach ($rows as $row) {
        if (normalizeCustomerPhone($row['phone_number'] ?? '') === $norm) {
            $matched[] = $row;
        }
    }
    return $matched;
}

/**
 * بک‌فیل: اتصال همه خودروهای بدون مشتری به مشتری (تکرارپذیر)
 */
function backfillCarCustomers(): array {
    global $pdo;
    $stats = ['cars_total' => 0, 'cars_linked' => 0, 'customers_created' => 0, 'skipped' => 0, 'error' => null];

    if (!customersSchemaReady()) {
        $stats['error'] = 'ساختار جدول مشتریان آماده نیست.';
        return $stats;
    }

    try {
        $before = (int)$pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn();
        $cars = $pdo->query('SELECT car_id, owner_name, phone_number, customer_id FROM cars')->fetchAll();
        if (!is_array($cars)) $cars = [];

        $stats['cars_total'] = count($cars);
        foreach ($cars as $car) {
            $car_id = (int)$car['car_id'];
            $customer_id = isset($car['customer_id']) && $car['customer_id'] !== null ? (int)$car['customer_id'] : 0;

            if ($customer_id > 0 && getCustomerById($customer_id)) {
                $stats['skipped']++;
                continue;
            }
            $linked = linkCarToCustomer($car_id, $car['phone_number'] ?? '', $car['owner_name'] ?? '');
            if ($linked) $stats['cars_linked']++;
        }

        $after = (int)$pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn();
        $stats['customers_created'] = max(0, $after - $before);

        // انتقال شماره‌ها به جدول چندشماره‌ای (تکرارپذیر)
        $phoneBackfill = backfillCustomerPhones();
        $stats['phones_backfilled'] = $phoneBackfill['phones_added'];
        if (!empty($phoneBackfill['error'])) {
            $stats['error'] = $phoneBackfill['error'];
        }
    } catch (Throwable $e) {
        $stats['error'] = $e->getMessage();
    }

    return $stats;
}

/**
 * بک‌فیل شماره‌های تماس مشتری (از شماره اصلی مشتری و تلفن خودروهای لینک‌شده)
 * اجرای مکرر بی‌خطر است و شماره‌های موجود را تکرار نمی‌کند.
 */
function backfillCustomerPhones(): array {
    global $pdo;
    $stats = ['phones_total' => 0, 'phones_added' => 0, 'error' => null];

    if (!customerPhonesSchemaReady()) {
        $stats['error'] = 'ساختار جدول شماره‌های تماس آماده نیست.';
        return $stats;
    }

    try {
        $before = (int)$pdo->query('SELECT COUNT(*) FROM customer_phones')->fetchColumn();

        // ۱) شماره اصلی هر مشتری
        $customers = $pdo->query('SELECT customer_id, phone_number FROM customers')->fetchAll();
        if (!is_array($customers)) $customers = [];
        foreach ($customers as $c) {
            $norm = normalizeCustomerPhone($c['phone_number'] ?? '');
            if ($norm === '') continue;
            addCustomerPhone((int)$c['customer_id'], $norm, null, true);
        }

        // ۲) تلفن خودروهای متصل به مشتری (شماره‌های کارکردی اپراتور)
        $cars = $pdo->query('SELECT car_id, customer_id, phone_number FROM cars
                             WHERE customer_id IS NOT NULL AND phone_number IS NOT NULL AND phone_number <> ""')->fetchAll();
        if (!is_array($cars)) $cars = [];
        foreach ($cars as $car) {
            if ((int)($car['customer_id'] ?? 0) <= 0) continue;
            addCustomerPhone((int)$car['customer_id'], $car['phone_number'] ?? '');
        }

        $after = (int)$pdo->query('SELECT COUNT(*) FROM customer_phones')->fetchColumn();
        $stats['phones_total'] = $after;
        $stats['phones_added'] = max(0, $after - $before);
    } catch (Throwable $e) {
        $stats['error'] = $e->getMessage();
    }

    return $stats;
}

/**
 * انتقال موجودی کیف پول بین دو خودروی یک مشتری
 * @return true|string موفقیت یا پیام خطا
 */
function transferCustomerWallet(int $from_car_id, int $to_car_id, int $amount, ?int $operator_id = null, ?string $notes = null, ?int $shift_id = null) {
    global $pdo;
    if ($amount <= 0) return 'مبلغ باید بزرگتر از صفر باشد.';
    if ($from_car_id === $to_car_id) return 'انتقال بین یک خودرو مجاز نیست.';

    try {
        $pdo->beginTransaction();

        // قفل ردیف‌ها با ترتیب ثابت برای جلوگیری از بن‌بست
        $ids = [$from_car_id, $to_car_id];
        sort($ids);
        $stmt = $pdo->prepare('SELECT car_id, plate_number, customer_id, wallet_balance FROM cars
                               WHERE car_id IN (?, ?) ORDER BY car_id FOR UPDATE');
        $stmt->execute($ids);
        $rows = $stmt->fetchAll();
        $byId = [];
        foreach ($rows as $r) {
            $byId[(int)$r['car_id']] = $r;
        }

        if (!isset($byId[$from_car_id]) || !isset($byId[$to_car_id])) {
            $pdo->rollBack();
            return 'خودروی مبدأ یا مقصد یافت نشد.';
        }

        $from = $byId[$from_car_id];
        $to = $byId[$to_car_id];

        if (empty($from['customer_id']) || (int)$from['customer_id'] !== (int)$to['customer_id']) {
            $pdo->rollBack();
            return 'این دو خودرو متعلق به یک مشتری نیستند؛ انتقال فقط بین خودروهای یک مشتری مجاز است.';
        }

        if ((int)$from['wallet_balance'] < $amount) {
            $pdo->rollBack();
            return 'موجودی کیف پول خودروی مبدأ کافی نیست.';
        }

        $noteText = trim((string)($notes ?? ''));
        if ($noteText === '') {
            $noteText = 'انتقال بین خودروهای یک مشتری';
        }

        $fromBalance = (int)$from['wallet_balance'] - $amount;
        $toBalance = (int)$to['wallet_balance'] + $amount;

        $stmt = $pdo->prepare('UPDATE cars SET wallet_balance = ? WHERE car_id = ?');
        $stmt->execute([$fromBalance, $from_car_id]);
        $stmt->execute([$toBalance, $to_car_id]);

        $debit = $pdo->prepare('INSERT INTO wallet_transactions
            (car_id, amount, type, reason, shift_id, operator_id, balance_after, notes)
            VALUES (?, ?, "debit", "adjustment", ?, ?, ?, ?)');
        $debit->execute([$from_car_id, $amount, $shift_id, $operator_id, $fromBalance,
            $noteText . ' → ' . $to['plate_number']]);

        $credit = $pdo->prepare('INSERT INTO wallet_transactions
            (car_id, amount, type, reason, shift_id, operator_id, balance_after, notes)
            VALUES (?, ?, "credit", "adjustment", ?, ?, ?, ?)');
        $credit->execute([$to_car_id, $amount, $shift_id, $operator_id, $toBalance,
            $noteText . ' ← ' . $from['plate_number']]);

        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        try { $pdo->rollBack(); } catch (Throwable $ignored) {}
        error_log('transferCustomerWallet: ' . $e->getMessage());
        return 'خطا در انتقال موجودی؛ دوباره تلاش کنید.';
    }
}
