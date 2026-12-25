<?php
require_once __DIR__.'/../includes/auth.php';
requireLogin();
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../controllers/car_controller.php';
header('Content-Type: application/json; charset=utf-8');

$q = trim($_GET['q'] ?? '');
if ($q === '' || mb_strlen($q) < 1 || mb_strlen($q) > 100) {
    echo json_encode(['ok' => true, 'models' => []]);
    exit;
}

$normalized = normalizePersianText($q);
$keyword = '%' . $normalized . '%';

$stmt = $pdo->prepare('
    SELECT name, type_group, default_tier_id 
    FROM vehicle_models 
    WHERE is_active = 1 
      AND (
          REPLACE(name, "\xE2\x80\x8C", " ") LIKE ?
          OR name LIKE ?
      )
    ORDER BY name
    LIMIT 20
');
$stmt->execute([$keyword, '%' . $q . '%']);
$models = $stmt->fetchAll();

echo json_encode(['ok' => true, 'models' => $models]);
