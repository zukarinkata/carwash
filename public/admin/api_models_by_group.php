<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAdmin();
require_once __DIR__ . '/../../includes/db.php';
header('Content-Type: application/json; charset=utf-8');

$type_group = trim($_GET['type_group'] ?? '');
if ($type_group === '') {
    echo json_encode(['ok' => false, 'msg' => 'گروه الزامی است']);
    exit;
}

$stmt = $pdo->prepare('SELECT name FROM vehicle_models WHERE type_group = ? AND is_active = 1 ORDER BY name');
$stmt->execute([$type_group]);
$names = $stmt->fetchAll(PDO::FETCH_COLUMN);

echo json_encode(['ok' => true, 'models' => $names]);
