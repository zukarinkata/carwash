<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/customer_controller.php';

function getCompletedVisitsCount(int $car_id): int {
    global $pdo;
    $stmt = $pdo->prepare('SELECT COUNT(*) AS cnt FROM car_visits 
                           WHERE car_id = ? AND status IN ("delivered","ready") AND payment_status = "paid"');
    $stmt->execute([$car_id]);
    return (int)($stmt->fetch()['cnt'] ?? 0);
}

/**
 * شمارش مراجعات کامل‌شده همه خودروهای یک مشتری (وفاداری مشترک)
 */
function getCompletedVisitsCountForCustomer(int $customer_id): int {
    global $pdo;
    if ($customer_id <= 0 || !customersSchemaReady()) return 0;
    $sql = 'SELECT COUNT(*) AS cnt FROM car_visits v
            JOIN cars c ON v.car_id = c.car_id
            WHERE c.customer_id = ? AND v.status IN ("delivered","ready") AND v.payment_status = "paid"';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$customer_id]);
    $row = $stmt->fetch();
    return (int)($row['cnt'] ?? 0);
}

function getLoyaltyFreeCount(): int {
    global $pdo;
    static $cache = null;
    if ($cache === null) {
        $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
        $stmt->execute(['loyalty_free_count']);
        $val = $stmt->fetchColumn();
        $cache = ($val !== false && (int)$val > 0) ? (int)$val : 5;
    }
    return $cache;
}

/**
 * دامنه شمارش وفاداری:
 *  - customer: مراجعات همه خودروهای یک مشتری با هم شمرده می‌شود (پیش‌فرض)
 *  - car: هر خودرو جداگانه (رفتار قدیمی)
 */
function getLoyaltyScope(): string {
    global $pdo;
    static $cache = null;
    if ($cache === null) {
        $val = false;
        try {
            $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
            $stmt->execute(['loyalty_scope']);
            $val = $stmt->fetchColumn();
        } catch (Throwable $e) {
            $val = false;
        }
        $value = is_string($val) ? strtolower(trim($val)) : '';
        $cache = ($value === 'car') ? 'car' : 'customer';
    }
    return $cache;
}

/**
 * تعداد مراجعات مؤثر وفاداری برای یک خودرو (بر اساس دامنه تنظیمشده)
 */
function getLoyaltyVisitCount(int $car_id): int {
    if (getLoyaltyScope() === 'customer') {
        $customer_id = getCustomerIdForCar($car_id);
        if ($customer_id) {
            return getCompletedVisitsCountForCustomer($customer_id);
        }
    }
    return getCompletedVisitsCount($car_id);
}

function isEligibleForFreeService(int $car_id): bool {
    $count = getLoyaltyVisitCount($car_id);
    $n = getLoyaltyFreeCount();
    return ($n > 0 && $count > 0 && $count % $n === 0);
}

/**
 * وضعیت پیشرفت وفاداری برای نمایش به اپراتور/مشتری
 */
function getLoyaltyProgress(int $car_id): array {
    $n = getLoyaltyFreeCount();
    $count = getLoyaltyVisitCount($car_id);
    $current = ($n > 0 && $count > 0) ? ($count % $n) : 0;
    if ($current === 0 && $count > 0 && $n > 0) $current = $n;

    return [
        'scope' => getLoyaltyScope(),
        'free_count' => $n,
        'visit_count' => $count,
        'current' => $current,
        'remaining' => max(0, $n - $current),
        'eligible' => isEligibleForFreeService($car_id),
    ];
}
