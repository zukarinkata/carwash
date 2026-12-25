<?php
require_once __DIR__ . '/../includes/auth.php';
requireAccountant();
require_once __DIR__ . '/../includes/jdf.php';
require_once __DIR__ . '/../controllers/visit_controller.php';

header('Content-Type: application/json; charset=utf-8');

$from = normalize_date_input($_GET['from'] ?? date('Y-m-01'));
$to   = normalize_date_input($_GET['to']   ?? date('Y-m-d'));
$action = $_GET['action'] ?? 'list';

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    echo json_encode(['ok' => false, 'msg' => 'فرمت تاریخ نامعتبر (YYYY-MM-DD)']);
    exit;
}

$validActions = ['list', 'income', 'popular_services', 'peak_hours', 'operational_summary'];
if (!in_array($action, $validActions)) {
    echo json_encode(['ok' => false, 'msg' => 'عملیات نامعتبر']);
    exit;
}

try {
    if ($action === 'list') {
        $summary = getOperationalSummary($from, $to);
        $list    = getVisitsInRange($from, $to);
        echo json_encode([
            'ok'      => true,
            'summary' => $summary,
            'list'    => $list
        ]);
    }
    elseif ($action === 'operational_summary') {
        echo json_encode(['ok' => true, 'summary' => getOperationalSummary($from, $to)]);
    }
    elseif ($action === 'income') {
        $period = $_GET['period'] ?? 'daily';
        $validPeriods = ['daily', 'weekly', 'monthly'];
        if (!in_array($period, $validPeriods)) $period = 'daily';
        $data = getIncomeByPeriod($period, $from, $to);
        echo json_encode(['ok' => true, 'data' => $data]);
    }
    elseif ($action === 'popular_services') {
        $data = getPopularServices($from, $to);
        echo json_encode(['ok' => true, 'data' => $data]);
    }
    elseif ($action === 'peak_hours') {
        $data = getPeakHours($from, $to);
        echo json_encode(['ok' => true, 'data' => $data]);
    }
    else {
        echo json_encode(['ok' => false, 'msg' => 'عملیات نامعتبر']);
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'msg' => 'خطای سرور']);
    error_log('API reports error: ' . $e->getMessage());
}