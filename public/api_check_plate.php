<?php
require_once __DIR__.'/../includes/auth.php';
requireLogin();
require_once __DIR__.'/../includes/db.php';
header('Content-Type: application/json; charset=utf-8');

$plate = trim($_GET['plate'] ?? '');
if ($plate === '' || mb_strlen($plate) < 2 || mb_strlen($plate) > 20) {
    echo json_encode(['ok' => false, 'msg' => 'پلاک نامعتبر است']);
    exit;
}

$stmt = $pdo->prepare('SELECT car_id, plate_number, model, color, owner_name, phone_number, type_group, tier_id
                        FROM cars WHERE plate_number = ?');
$stmt->execute([$plate]);
$car = $stmt->fetch();

if ($car) {
    if ($car['tier_id']) {
        $tStmt = $pdo->prepare('SELECT name, multiplier FROM tiers WHERE tier_id = ?');
        $tStmt->execute([$car['tier_id']]);
        $tier = $tStmt->fetch();
        $car['tier_name'] = $tier ? $tier['name'] : null;
        $car['tier_multiplier'] = $tier ? (float)$tier['multiplier'] : null;
    }
    echo json_encode(['ok' => true, 'exists' => true, 'car' => $car]);
} else {
    echo json_encode(['ok' => true, 'exists' => false]);
}