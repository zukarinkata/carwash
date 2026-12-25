<?php
require_once __DIR__.'/../includes/auth.php';
requireOperator();
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../controllers/car_controller.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'msg' => 'درخواست نامعتبر']);
    exit;
}

$input = getJsonBody();
$name = trim($input['name'] ?? '');
$type_group = trim($input['type_group'] ?? '');
$tier_id = !empty($input['tier_id']) ? (int)$input['tier_id'] : null;

if ($name === '' || $type_group === '' || mb_strlen($name) > 100) {
    echo json_encode(['ok' => false, 'msg' => 'نام مدل و گروه خودرو الزامی است']);
    exit;
}

if ($tier_id !== null && $tier_id <= 0) {
    echo json_encode(['ok' => false, 'msg' => 'شناسه تیپ نامعتبر است']);
    exit;
}

$existing = getVehicleModelByName($name);
if ($existing) {
    echo json_encode(['ok' => false, 'msg' => 'این مدل از قبل در سیستم ثبت شده است']);
    exit;
}

$validGroup = $pdo->prepare('SELECT type_group FROM vehicle_type_groups WHERE type_group = ? AND is_active = 1');
$validGroup->execute([$type_group]);
if (!$validGroup->fetch()) {
    echo json_encode(['ok' => false, 'msg' => 'گروه خودرو نامعتبر است']);
    exit;
}

$stmt = $pdo->prepare('INSERT INTO vehicle_models (name, type_group, default_tier_id) VALUES (?, ?, ?)');
$stmt->execute([$name, $type_group, $tier_id ?: null]);

echo json_encode([
    'ok' => true,
    'msg' => 'مدل با موفقیت اضافه شد',
    'model' => ['name' => $name, 'type_group' => $type_group, 'default_tier_id' => $tier_id]
]);
