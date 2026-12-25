<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../controllers/car_controller.php';
require_once __DIR__ . '/../controllers/customer_controller.php';
require_once __DIR__ . '/../controllers/loyalty_controller.php';
header('Content-Type: application/json; charset=utf-8');

$carId = isset($_GET['car_id']) ? (int)$_GET['car_id'] : 0;
$phone = trim((string)($_GET['phone'] ?? ''));
$q = trim((string)($_GET['q'] ?? ''));

function apiCustomerResponse(array $payload): void {
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

$customer = null;
$cars = [];
$found = false;

if ($carId > 0) {
    $car = getCarById($carId);
    if ($car) {
        $found = true;
        $customerId = getCustomerIdForCar($carId);
        if ($customerId) {
            $customer = getCustomerById($customerId);
            $cars = getCustomerCars($customerId);
        }
    }
} elseif ($phone !== '') {
    $cars = findCarsByPhoneInput($phone);
    if (!empty($cars)) {
        $found = true;
        $customer = findCustomerByPhone($phone);
        if (!$customer) {
            $customerId = (int)($cars[0]['customer_id'] ?? 0);
            if ($customerId > 0) $customer = getCustomerById($customerId);
        }
    }
} elseif ($q !== '') {
    $cars = searchCars($q);
    if (!empty($cars)) {
        $found = true;
        $customerId = (int)($cars[0]['customer_id'] ?? 0);
        if ($customerId > 0) $customer = getCustomerById($customerId);
    }
} else {
    apiCustomerResponse(['ok' => false, 'msg' => 'پارامتر car_id یا phone یا q لازم است.']);
}

$stats = null;
$loyalty = null;
if ($customer && isset($customer['customer_id'])) {
    $stats = getCustomerStats((int)$customer['customer_id']);
}
if ($carId > 0) {
    $loyalty = getLoyaltyProgress($carId);
}

$normalizedPhone = $phone !== '' ? normalizeCustomerPhone($phone) : ($customer['phone_number'] ?? null);

apiCustomerResponse([
    'ok' => true,
    'found' => $found,
    'customer' => $customer,
    'stats' => $stats,
    'loyalty' => $loyalty,
    'cars' => $cars,
    'car_count' => count($cars),
    'current_car_id' => $carId > 0 ? $carId : null,
    'phone' => $normalizedPhone,
]);
