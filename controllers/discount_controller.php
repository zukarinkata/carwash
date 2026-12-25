<?php
require_once __DIR__ . '/../includes/db.php';

function ensureDiscountMessagingTables(): void {
    global $pdo;
    static $done = false;
    if ($done) return;
    if (!method_exists($pdo, 'exec')) {
        $done = true;
        return;
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS `discount_targets` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `discount_id` INT UNSIGNED NOT NULL,
        `car_id` INT UNSIGNED DEFAULT NULL,
        `phone_number` VARCHAR(20) DEFAULT NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (`discount_id`) REFERENCES `discounts`(`discount_id`) ON DELETE CASCADE,
        FOREIGN KEY (`car_id`) REFERENCES `cars`(`car_id`) ON DELETE CASCADE,
        INDEX `idx_discount_targets_discount` (`discount_id`),
        INDEX `idx_discount_targets_car` (`car_id`),
        INDEX `idx_discount_targets_phone` (`phone_number`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done = true;
}

function validateDiscount(string $code, int $orderTotal, ?int $carId = null, ?string $phoneNumber = null): ?array {
    global $pdo;
    ensureDiscountMessagingTables();
    $stmt = $pdo->prepare('SELECT * FROM discounts WHERE code = ? AND is_active = 1');
    $stmt->execute([$code]);
    $discount = $stmt->fetch();
    if (!$discount) return ['valid' => false, 'msg' => 'کد تخفیف نامعتبر است'];

    if ($discount['valid_from'] && $discount['valid_from'] > date('Y-m-d')) {
        return ['valid' => false, 'msg' => 'کد تخفیف هنوز فعال نشده است'];
    }
    if ($discount['valid_to'] && $discount['valid_to'] < date('Y-m-d')) {
        return ['valid' => false, 'msg' => 'کد تخفیف منقضی شده است'];
    }
    if ($discount['max_uses'] !== null && $discount['used_count'] >= $discount['max_uses']) {
        return ['valid' => false, 'msg' => 'سقف استفاده از این کد تکمیل شده است'];
    }

    $targetStatus = getDiscountTargetStatus((int)$discount['discount_id'], $carId, $phoneNumber);
    if (!$targetStatus['allowed']) {
        return ['valid' => false, 'msg' => 'این کد تخفیف برای این مشتری فعال نیست'];
    }

    $discountAmount = 0;
    if ($discount['type'] === 'percentage') {
        $discountAmount = (int)round($orderTotal * $discount['value'] / 100);
    } else {
        $discountAmount = min((int)$discount['value'], $orderTotal);
    }

    return [
        'valid' => true,
        'discount_id' => (int)$discount['discount_id'],
        'type' => $discount['type'],
        'value' => (int)$discount['value'],
        'amount' => $discountAmount,
        'targeted' => $targetStatus['targeted'],
        'msg' => 'تخفیف اعمال شد'
    ];
}

function getDiscountTargetStatus(int $discountId, ?int $carId = null, ?string $phoneNumber = null): array {
    global $pdo;
    ensureDiscountMessagingTables();
    $stmt = $pdo->prepare('SELECT car_id, phone_number FROM discount_targets WHERE discount_id = ?');
    $stmt->execute([$discountId]);
    $targets = $stmt->fetchAll();
    if (empty($targets)) {
        return ['targeted' => false, 'allowed' => true];
    }

    $phone = normalizeDiscountPhone($phoneNumber ?? '');
    foreach ($targets as $target) {
        $targetCarId = (int)($target['car_id'] ?? 0);
        $targetPhone = normalizeDiscountPhone((string)($target['phone_number'] ?? ''));
        if ($carId && $targetCarId && $targetCarId === $carId) {
            return ['targeted' => true, 'allowed' => true];
        }
        if ($phone !== '' && $targetPhone !== '' && $targetPhone === $phone) {
            return ['targeted' => true, 'allowed' => true];
        }
    }
    return ['targeted' => true, 'allowed' => false];
}

function normalizeDiscountPhone(string $phone): string {
    $phone = trim($phone);
    $phone = str_replace([' ', '-', '(', ')'], '', $phone);
    $map = ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9'];
    $phone = strtr($phone, $map);
    if (strpos($phone, '+98') === 0) return '0' . substr($phone, 3);
    if (strpos($phone, '98') === 0 && strlen($phone) === 12) return '0' . substr($phone, 2);
    return $phone;
}

function applyDiscount(int $discount_id): bool {
    global $pdo;
    $stmt = $pdo->prepare('UPDATE discounts SET used_count = used_count + 1 WHERE discount_id = ?');
    return $stmt->execute([$discount_id]);
}

function getDiscounts(): array {
    global $pdo;
    ensureDiscountMessagingTables();
    return $pdo->query('SELECT d.*, (SELECT COUNT(*) FROM discount_targets dt WHERE dt.discount_id = d.discount_id) AS target_count
                        FROM discounts d
                        ORDER BY d.created_at DESC')->fetchAll();
}

function getDiscount(int $id): ?array {
    global $pdo;
    $stmt = $pdo->prepare('SELECT * FROM discounts WHERE discount_id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function createDiscount(array $data): int {
    global $pdo;
    $stmt = $pdo->prepare('INSERT INTO discounts (code, type, value, max_uses, valid_from, valid_to)
                           VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        strtoupper(trim($data['code'])),
        $data['type'] ?? 'percentage',
        (int)$data['value'],
        !empty($data['max_uses']) ? (int)$data['max_uses'] : null,
        $data['valid_from'] ?: null,
        $data['valid_to'] ?: null
    ]);
    return (int)$pdo->lastInsertId();
}

function getDiscountTargets(int $discountId): array {
    global $pdo;
    ensureDiscountMessagingTables();
    $stmt = $pdo->prepare('SELECT dt.*, c.plate_number, c.model, c.owner_name
                           FROM discount_targets dt
                           LEFT JOIN cars c ON dt.car_id = c.car_id
                           WHERE dt.discount_id = ?
                           ORDER BY dt.created_at DESC');
    $stmt->execute([$discountId]);
    return $stmt->fetchAll();
}

function addDiscountTarget(int $discountId, ?int $carId = null, ?string $phoneNumber = null): bool {
    global $pdo;
    ensureDiscountMessagingTables();
    $phone = normalizeDiscountPhone($phoneNumber ?? '');
    if ($discountId <= 0 || (!$carId && $phone === '')) return false;

    $check = $pdo->prepare('SELECT id FROM discount_targets WHERE discount_id = ? AND ((car_id <=> ?) OR (phone_number <=> ?)) LIMIT 1');
    $check->execute([$discountId, $carId ?: null, $phone ?: null]);
    if ($check->fetchColumn()) return true;

    $stmt = $pdo->prepare('INSERT INTO discount_targets (discount_id, car_id, phone_number) VALUES (?, ?, ?)');
    return $stmt->execute([$discountId, $carId ?: null, $phone ?: null]);
}

function deleteDiscountTarget(int $id): bool {
    global $pdo;
    ensureDiscountMessagingTables();
    $stmt = $pdo->prepare('DELETE FROM discount_targets WHERE id = ?');
    return $stmt->execute([$id]);
}

function findDiscountTargetCandidates(string $search = '', int $limit = 50): array {
    global $pdo;
    $search = trim($search);
    if ($search === '') {
        $stmt = $pdo->prepare('SELECT car_id, plate_number, model, owner_name, phone_number FROM cars ORDER BY registration_date DESC LIMIT ?');
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
    $like = '%' . $search . '%';
    $stmt = $pdo->prepare('SELECT car_id, plate_number, model, owner_name, phone_number
                           FROM cars
                           WHERE plate_number LIKE ? OR owner_name LIKE ? OR phone_number LIKE ?
                           ORDER BY registration_date DESC
                           LIMIT ?');
    $stmt->bindValue(1, $like);
    $stmt->bindValue(2, $like);
    $stmt->bindValue(3, $like);
    $stmt->bindValue(4, $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function formatDiscountValue(array $discount): string {
    if (($discount['type'] ?? '') === 'percentage') {
        return (int)$discount['value'] . ' درصد';
    }
    return number_format((int)($discount['value'] ?? 0)) . ' تومان';
}

function buildDiscountValidityLine(array $discount): string {
    $parts = [];
    if (!empty($discount['valid_from'])) $parts[] = 'از ' . $discount['valid_from'];
    if (!empty($discount['valid_to'])) $parts[] = 'تا ' . $discount['valid_to'];
    return $parts ? 'اعتبار: ' . implode(' ', $parts) : '';
}

function updateDiscount(int $id, array $data): bool {
    global $pdo;
    $sets = [];
    $params = [];
    foreach (['code', 'type', 'value', 'max_uses', 'valid_from', 'valid_to', 'is_active'] as $f) {
        if (isset($data[$f])) {
            $sets[] = "{$f} = ?";
            $params[] = $f === 'code' ? strtoupper(trim($data[$f])) : $data[$f];
        }
    }
    if (empty($sets)) return false;
    $params[] = $id;
    return $pdo->prepare('UPDATE discounts SET ' . implode(', ', $sets) . ' WHERE discount_id = ?')->execute($params);
}

function deleteDiscount(int $id): bool {
    global $pdo;
    return $pdo->prepare('DELETE FROM discounts WHERE discount_id = ?')->execute([$id]);
}
