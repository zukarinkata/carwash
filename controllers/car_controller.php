<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/customer_controller.php';

/**
 * دریافت اطلاعات خودرو بر اساس شماره پلاک
 */
function getCarByPlate(string $plate) {
    global $pdo;
    $stmt = $pdo->prepare('SELECT * FROM cars WHERE plate_number = ?');
    $stmt->execute([$plate]);
    return $stmt->fetch();
}

/**
 * دریافت اطلاعات خودرو بر اساس شناسه
 */
function getCarById(int $id) {
    global $pdo;
    $stmt = $pdo->prepare('SELECT * FROM cars WHERE car_id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch();
}

/**
 * ایجاد خودرو جدید با مدیریت صحیح مقادیر خالی
 * @param int|null $customer_id اتصال صریح به مشتری (پس از تشخیصِ اپراتور یا از پروفایل مشتری)
 */
function createCar(array $data, ?int $customer_id = null): int {
    global $pdo;

    // تبدیل رشته خالی به null برای فیلدهای عددی
    $tier_id = isset($data['tier_id']) && $data['tier_id'] !== '' ? (int)$data['tier_id'] : null;
    $type_group = !empty($data['type_group']) ? $data['type_group'] : 'passenger_domestic';

    $sql = 'INSERT INTO cars (plate_number, model, color, owner_name, phone_number, notes, type_group, tier_id)
            VALUES (:plate, :model, :color, :owner, :phone, :notes, :type_group, :tier_id)';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':plate'      => trim($data['plate_number'] ?? ''),
        ':model'      => trim($data['model'] ?? ''),
        ':color'      => !empty($data['color']) ? trim($data['color']) : null,
        ':owner'      => !empty($data['owner_name']) ? trim($data['owner_name']) : null,
        ':phone'      => !empty($data['phone_number']) ? trim($data['phone_number']) : null,
        ':notes'      => !empty($data['notes']) ? trim($data['notes']) : null,
        ':type_group' => $type_group,
        ':tier_id'    => $tier_id,
    ]);
    $carId = (int)$pdo->lastInsertId();

    // اتصال خودرو به مشتری (مشتریان چند خودرویی با شماره تلفن گروه‌بندی می‌شوند؛
    // اگر مشتری از قبل تشخیص داده شده باشد، اتصال صریح انجام می‌شود)
    linkCarToCustomer($carId, $data['phone_number'] ?? '', $data['owner_name'] ?? '', $customer_id);

    $modelName = trim($data['model'] ?? '');
    if ($modelName !== '' && !getVehicleModelByName($modelName)) {
        $stmtM = $pdo->prepare('INSERT IGNORE INTO vehicle_models (name, type_group) VALUES (?, ?)');
        $stmtM->execute([$modelName, $type_group]);
    }

    return $carId;
}

/**
 * به‌روزرسانی اطلاعات خودرو
 */
function updateCar(int $car_id, array $data): bool {
    global $pdo;

    $sets = [];
    $params = [];

    // فقط فیلدهایی که واقعاً ارسال شدن رو آپدیت کن
    if (isset($data['plate_number'])) { $sets[] = 'plate_number = :plate'; $params[':plate'] = trim($data['plate_number']); }
    if (isset($data['model'])) {
        $sets[] = 'model = :model';
        $params[':model'] = trim($data['model']);
        // type_group از مدل فقط وقتی از فرم ارسال نشده
        if (!isset($data['type_group']) && !isset($data['_type_group_set'])) {
            $model_info = getVehicleModelByName(trim($data['model']));
            $data['type_group'] = $model_info['type_group'] ?? null;
        }
    }
    if (isset($data['color'])) { $sets[] = 'color = :color'; $params[':color'] = trim($data['color']); }
    if (isset($data['owner_name'])) { $sets[] = 'owner_name = :owner'; $params[':owner'] = trim($data['owner_name']); }
    if (isset($data['phone_number'])) { $sets[] = 'phone_number = :phone'; $params[':phone'] = trim($data['phone_number']); }
    if (isset($data['notes'])) { $sets[] = 'notes = :notes'; $params[':notes'] = trim($data['notes']); }

    if (isset($data['type_group'])) {
        $sets[] = 'type_group = :type_group';
        $params[':type_group'] = $data['type_group'];
    }

    if (isset($data['tier_id'])) {
        $sets[] = 'tier_id = :tier_id';
        $params[':tier_id'] = ($data['tier_id'] !== '' && $data['tier_id'] !== null) ? (int)$data['tier_id'] : null;
    }

    if (empty($sets)) return false;

    $params[':id'] = $car_id;
    $sql = 'UPDATE cars SET ' . implode(', ', $sets) . ' WHERE car_id = :id';
    $stmt = $pdo->prepare($sql);
    $result = $stmt->execute($params);
    if (!$result) return false;

    // همگام‌سازی مشتری در صورت تغییر تلفن/نام مالک (مشتریان چند خودرویی)
    if (array_key_exists('customer_id', $data) && (int)$data['customer_id'] > 0) {
        // اتصال صریح به مشتریِ انتخاب‌شده (تشخیص زندهٔ اپراتور یا پروفایل مشتری)
        $phone = $data['phone_number'] ?? null;
        $owner = $data['owner_name'] ?? null;
        linkCarToCustomer($car_id, is_string($phone) ? $phone : null, is_string($owner) ? $owner : null, (int)$data['customer_id']);
    } elseif (array_key_exists('phone_number', $data) || array_key_exists('owner_name', $data)) {
        $phone = $data['phone_number'] ?? null;
        $owner = $data['owner_name'] ?? null;
        syncCarCustomer($car_id, is_string($phone) ? $phone : null, is_string($owner) ? $owner : null);
    } elseif (!array_key_exists('customer_id', $data)) {
        // خودروهای قدیمی بدون لینک مشتری، هنگام اولین ویرایش لینک می‌شوند
        $stmtC = $pdo->prepare('SELECT customer_id, phone_number, owner_name FROM cars WHERE car_id = ?');
        $stmtC->execute([$car_id]);
        $carRow = $stmtC->fetch();
        if ($carRow && (empty($carRow['customer_id']) || $carRow['customer_id'] === null)) {
            linkCarToCustomer($car_id, $carRow['phone_number'] ?? '', $carRow['owner_name'] ?? '');
        }
    }

    return true;
}

/**
 * جستجوی خودروها بر اساس پلاک، مالک یا تلفن
 */
function searchCars(string $q): array {
    global $pdo;
    $keyword = '%' . $q . '%';
    if (customersSchemaReady()) {
        $sql = 'SELECT c.*, cu.full_name AS customer_name,
                       (SELECT COUNT(*) FROM cars x WHERE x.customer_id = c.customer_id) AS customer_car_count
                FROM cars c
                LEFT JOIN customers cu ON cu.customer_id = c.customer_id
                WHERE c.plate_number LIKE ? OR c.owner_name LIKE ? OR c.phone_number LIKE ?
                ORDER BY c.car_id DESC LIMIT 50';
    } else {
        $sql = 'SELECT * FROM cars WHERE plate_number LIKE ? OR owner_name LIKE ? OR phone_number LIKE ? ORDER BY car_id DESC LIMIT 50';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$keyword, $keyword, $keyword]);
    $rows = $stmt->fetchAll();
    return is_array($rows) ? $rows : [];
}

/**
 * دریافت تاریخچه مراجعات یک خودرو
 */
function getCarVisits(int $car_id): array {
    global $pdo;
    require_once __DIR__ . '/../includes/jdf.php';
    $stmt = $pdo->prepare('SELECT v.*, 
                           (SELECT GROUP_CONCAT(s.service_name SEPARATOR " + ") FROM visit_services vs JOIN services s ON vs.service_id = s.service_id WHERE vs.visit_id = v.visit_id) as services_list
                           FROM car_visits v WHERE v.car_id = ? ORDER BY v.visit_date DESC');
    $stmt->execute([$car_id]);
    $visits = $stmt->fetchAll();
    foreach ($visits as &$v) {
        $v['visit_date_shamsi'] = jdate('Y/m/d H:i', strtotime($v['visit_date']));
    }
    return $visits;
}

/**
 * دریافت لیست خودروها به صورت صفحه‌بندی شده
 */
function getAllCarsPaginated(int $page = 1, int $perPage = 50): array {
    global $pdo;
    $offset = ($page - 1) * $perPage;
    if (customersSchemaReady()) {
        $sql = 'SELECT c.*, t.name as tier_name, cu.full_name AS customer_name,
                       (SELECT COUNT(*) FROM cars x WHERE x.customer_id = c.customer_id) AS customer_car_count
                FROM cars c
                LEFT JOIN tiers t ON c.tier_id = t.tier_id
                LEFT JOIN customers cu ON cu.customer_id = c.customer_id
                ORDER BY c.registration_date DESC
                LIMIT :limit OFFSET :offset';
    } else {
        $sql = 'SELECT c.*, t.name as tier_name
                FROM cars c
                LEFT JOIN tiers t ON c.tier_id = t.tier_id
                ORDER BY c.registration_date DESC
                LIMIT :limit OFFSET :offset';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();
    return is_array($rows) ? $rows : [];
}

/**
 * تعداد کل خودروها
 */
function getTotalCarsCount(): int {
    global $pdo;
    $stmt = $pdo->query('SELECT COUNT(*) as cnt FROM cars');
    return (int)($stmt->fetch()['cnt'] ?? 0);
}

/**
 * دریافت تمام مدل‌های خودرو
 */
function getAllVehicleModels(): array {
    global $pdo;
    return $pdo->query('SELECT * FROM vehicle_models WHERE is_active = 1 ORDER BY name')->fetchAll();
}

/**
 * نرمال‌سازی متن فارسی: تبدیل نیمفاصله و فاصله‌های اضافی به یک فاصله ساده
 */
function normalizePersianText(string $text): string {
    $text = str_replace("\xE2\x80\x8C", ' ', $text);
    $text = str_replace("\xC2\xA0", ' ', $text);
    $text = preg_replace('/\s+/', ' ', $text);
    return trim($text);
}

/**
 * دریافت اطلاعات یک مدل خودرو بر اساس نام
 * جستجو با نرمال‌سازی نیمفاصله و فاصله‌ها
 */
function getVehicleModelByName(string $name): ?array {
    global $pdo;
    if (empty($name)) return null;

    $normalized = normalizePersianText($name);

    $stmt = $pdo->prepare('SELECT * FROM vehicle_models WHERE is_active = 1');
    $stmt->execute();
    $allModels = $stmt->fetchAll();

    foreach ($allModels as $model) {
        $modelNameNormalized = normalizePersianText($model['name']);
        if ($modelNameNormalized === $normalized) {
            return $model;
        }
    }

    foreach ($allModels as $model) {
        $modelNameNormalized = normalizePersianText($model['name']);
        if (str_starts_with($modelNameNormalized, $normalized) || str_starts_with($normalized, $modelNameNormalized)) {
            return $model;
        }
    }

    return null;
}

/**
 * دریافت تمام تیپ‌های فعال
 */
function getAllTiers(): array {
    global $pdo;
    return $pdo->query('SELECT * FROM tiers WHERE is_active = 1 ORDER BY multiplier')->fetchAll();
}

/**
 * آیا قیمت‌گذاری تیپ فعال است؟
 */
function isTierPricingActive(): bool {
    require_once __DIR__ . '/settlement_controller.php';
    return isTierPricingEnabled();
}