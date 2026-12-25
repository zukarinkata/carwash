<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../controllers/settlement_controller.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $today = date('Y-m-d');

    // In queue (waiting + in_progress — includes unfinished from previous days)
    $stmt = $pdo->prepare('SELECT COUNT(*) AS c FROM car_visits WHERE DATE(visit_date) = ? OR (status IN ("waiting","in_progress") AND DATE(visit_date) < ?)');
    $stmt->execute([$today, $today]);
    $inQueue = (int)($stmt->fetch()['c'] ?? 0);

    // Ready
    $stmt = $pdo->prepare('SELECT COUNT(*) AS c FROM car_visits WHERE DATE(visit_date) = ? AND status = "ready"');
    $stmt->execute([$today]);
    $ready = (int)($stmt->fetch()['c'] ?? 0);

    // Today's income
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(vp.amount),0) AS s FROM visit_payments vp JOIN car_visits v ON vp.visit_id = v.visit_id WHERE DATE(v.visit_date) = ?');
    $stmt->execute([$today]);
    $income = (float)($stmt->fetch()['s'] ?? 0);

    // Total today
    $stmt = $pdo->prepare('SELECT COUNT(*) AS c FROM car_visits WHERE DATE(visit_date) = ?');
    $stmt->execute([$today]);
    $totalToday = (int)($stmt->fetch()['c'] ?? 0);

    echo json_encode([
        'ok' => true,
        'in_queue' => $inQueue,
        'ready' => $ready,
        'income' => $income,
        'total_today' => $totalToday,
        'income_fmt' => number_format($income),
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'msg' => 'خطای سرور']);
    error_log('API dashboard error: ' . $e->getMessage());
}
