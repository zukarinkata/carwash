<?php
/**
 * تشخیص زندهٔ مشتری هنگام ثبت خودرو/مراجعه
 *
 * پارامترها:
 *   phone : شماره تلفن (نرمال‌سازی و تطبیق دقیق با همه شماره‌های مشتری)
 *   q     : نام/پلاک/بخشی از شماره (برای پیشنهاد مشتریان موجود)
 *
 * خروجی: { ok, exact, matches: [...] } — اگر مشتری‌ای پیدا نشود matches خالی است
 * و فرم باید پروفایل جدید بسازد (هیچ ادغام خودکاری انجام نمی‌شود).
 */
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../controllers/customer_controller.php';
header('Content-Type: application/json; charset=utf-8');

function apiLookupResponse(array $payload): void {
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

$phone = trim((string)($_GET['phone'] ?? ''));
$q = trim((string)($_GET['q'] ?? ''));
$norm = normalizeCustomerPhone($phone);
$limit = max(1, min(10, (int)($_GET['limit'] ?? 6)));

$raw = [];
$exact = false;

if ($norm !== '') {
    $found = findCustomerByPhone($norm);
    if ($found) {
        $raw[] = $found;
        $exact = true;
    } else {
        // تطبیق دقیق نبود؛ احتمالاً شماره ناقص/اشتباه است — جستجوی شبیه
        $raw = searchCustomers($norm, $limit);
    }
} elseif ($q !== '') {
    $raw = searchCustomers($q, $limit);
} else {
    apiLookupResponse(['ok' => false, 'msg' => 'پارامتر phone یا q لازم است.', 'matches' => []]);
}

$byId = [];
foreach ($raw as $row) {
    $cid = (int)($row['customer_id'] ?? 0);
    if ($cid > 0) $byId[$cid] = $row;
}

$matches = [];
if (!empty($byId)) {
    $ids = array_keys($byId);
    $overview = getCustomersOverview($ids);
    foreach ($ids as $cid) {
        $row = $byId[$cid];
        $info = $overview[$cid] ?? ['plates' => [], 'cars' => [], 'visit_count' => 0, 'last_visit' => null];
        $phones = [];
        foreach (getCustomerPhones($cid) as $p) {
            $phones[] = [
                'phone_number' => $p['phone_number'] ?? '',
                'is_primary' => (int)($p['is_primary'] ?? 0) === 1,
            ];
        }
        $primary = normalizeCustomerPhone($row['phone_number'] ?? '');
        if ($primary !== '' && empty(array_filter($phones, fn($p) => $p['phone_number'] === $primary))) {
            array_unshift($phones, ['phone_number' => $primary, 'is_primary' => true]);
        }
        $matches[] = [
            'customer_id' => $cid,
            'full_name' => $row['full_name'] ?? '',
            'phone_number' => $primary,
            'phones' => $phones,
            'car_count' => count($info['plates']),
            'plates' => array_slice($info['plates'], 0, 6),
            'cars' => array_slice($info['cars'], 0, 6),
            'visit_count' => (int)$info['visit_count'],
        ];
    }
}

apiLookupResponse([
    'ok' => true,
    'exact' => $exact,
    'query' => ['phone' => $phone, 'normalized' => $norm, 'q' => $q],
    'matches' => $matches,
]);
