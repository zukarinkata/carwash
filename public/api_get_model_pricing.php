<?php
require_once __DIR__.'/../includes/auth.php';
requireLogin();
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../controllers/car_controller.php';
require_once __DIR__.'/../controllers/visit_controller.php';
header('Content-Type: application/json; charset=utf-8');

$model = trim($_GET['model'] ?? '');
$tier_id = !empty($_GET['tier_id']) ? (int)$_GET['tier_id'] : null;
$type_group_param = trim($_GET['type_group'] ?? '');

if (mb_strlen($model) > 100) {
    echo json_encode(['ok' => false, 'msg' => 'نام مدل نامعتبر است']);
    exit;
}

if ($model === '' && $type_group_param === '') {
    echo json_encode(['ok' => false, 'msg' => 'نام مدل یا گروه خودرو الزامی است']);
    exit;
}

if ($tier_id !== null && $tier_id <= 0) {
    echo json_encode(['ok' => false, 'msg' => 'شناسه تیپ نامعتبر است']);
    exit;
}

$modelInfo = null;
if ($model !== '') {
    // جستجوی جزئی در مدل‌ها
    $keyword = '%' . $model . '%';
    $stmt = $pdo->prepare('SELECT * FROM vehicle_models WHERE is_active = 1 AND name LIKE ? LIMIT 1');
    $stmt->execute([$keyword]);
    $modelInfo = $stmt->fetch();

    // اگر پیدا نشد، تلاش مجدد با نرمال‌سازی
    if (!$modelInfo) {
        $modelInfo = getVehicleModelByName($model);
    }
}

// اگر مدل پیدا شد، از اطلاعات اون استفاده کن
// اگر پیدا نشد و type_group از فرم ارسال شده، از اون استفاده کن
// اگر پیدا نشد و type_group هم نیست، خالی برگردان
if ($modelInfo) {
    $type_group = $modelInfo['type_group'];
    $default_tier = $modelInfo['default_tier_id'] ?? null;
    if ($tier_id === null && $default_tier) {
        $tier_id = (int)$default_tier;
    }
} elseif ($type_group_param) {
    $type_group = $type_group_param;
} else {
    // مدل پیدا نشد و گروه هم مشخص نیست
    echo json_encode([
        'ok'    => true,
        'found' => false,
        'msg'   => 'خودرو موجود نیست'
    ]);
    exit;
}

$services = $pdo->query('SELECT * FROM services WHERE is_active = 1 ORDER BY category, service_name')->fetchAll();
$prices = [];
foreach ($services as $srv) {
    $prices[] = [
        'service_id'   => $srv['service_id'],
        'service_name' => $srv['service_name'],
        'price'        => getServicePrice($srv['service_name'], $type_group, $tier_id)
    ];
}

echo json_encode([
    'ok'          => true,
    'found'       => $modelInfo !== null,
    'matched_name'=> $modelInfo['name'] ?? null,
    'type_group'  => $type_group,
    'tier_id'     => $tier_id,
    'has_default_tier' => ($modelInfo['default_tier_id'] ?? null) !== null,
    'prices'      => $prices
]);
