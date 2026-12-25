<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../controllers/discount_controller.php';
require_once __DIR__ . '/../controllers/visit_controller.php';
require_once __DIR__ . '/../controllers/bot_controller.php';

header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'GET') {
        $action = $_GET['action'] ?? 'list';
        if ($action === 'list' && isAdmin()) {
            echo json_encode(['ok' => true, 'data' => getDiscounts()]);
        } elseif ($action === 'targets' && isAdmin()) {
            $id = (int)($_GET['discount_id'] ?? 0);
            echo json_encode(['ok' => true, 'data' => getDiscountTargets($id)]);
        } elseif ($action === 'customers' && isAdmin()) {
            $q = trim($_GET['q'] ?? '');
            echo json_encode(['ok' => true, 'data' => findDiscountTargetCandidates($q)]);
        } elseif ($action === 'validate') {
            $code = trim($_GET['code'] ?? '');
            $total = (int)($_GET['total'] ?? 0);
            $visitId = (int)($_GET['visit_id'] ?? 0);
            $visit = $visitId > 0 ? getVisitById($visitId) : null;
            if (!$code) {
                echo json_encode(['ok' => false, 'msg' => 'کد تخفیف را وارد کنید']);
            } else {
                $result = validateDiscount($code, $total, $visit ? (int)$visit['car_id'] : null, $visit['phone_number'] ?? null);
                echo json_encode(['ok' => $result['valid'], 'data' => $result, 'msg' => $result['msg']]);
            }
        } else {
            echo json_encode(['ok' => false, 'msg' => 'عملیات نامعتبر']);
        }
        exit;
    }

    if ($method === 'POST') {
        if (!isAdmin()) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msg' => 'دسترسی غیرمجاز']);
            exit;
        }
        $input = getJsonBody();
        $action = $input['action'] ?? '';

        if ($action === 'create') {
            if (empty($input['code']) || empty($input['value'])) {
                echo json_encode(['ok' => false, 'msg' => 'کد و مقدار تخفیف الزامی است']);
                exit;
            }
            $id = createDiscount($input);
            echo json_encode(['ok' => true, 'msg' => 'تخفیف ایجاد شد', 'id' => $id]);
        } elseif ($action === 'update') {
            $id = (int)($input['id'] ?? 0);
            $ok = updateDiscount($id, $input);
            echo json_encode(['ok' => $ok, 'msg' => $ok ? 'بهروزرسانی شد' : 'خطا']);
        } elseif ($action === 'delete') {
            $id = (int)($input['id'] ?? 0);
            $ok = deleteDiscount($id);
            echo json_encode(['ok' => $ok, 'msg' => $ok ? 'حذف شد' : 'خطا']);
        } elseif ($action === 'apply') {
            $id = (int)($input['discount_id'] ?? 0);
            $ok = applyDiscount($id);
            echo json_encode(['ok' => $ok]);
        } elseif ($action === 'add_target') {
            $id = (int)($input['discount_id'] ?? 0);
            $carId = !empty($input['car_id']) ? (int)$input['car_id'] : null;
            $phone = trim((string)($input['phone_number'] ?? ''));
            $ok = addDiscountTarget($id, $carId, $phone ?: null);
            echo json_encode(['ok' => $ok, 'msg' => $ok ? 'مشتری به این کد اضافه شد' : 'مشتری نامعتبر است']);
        } elseif ($action === 'delete_target') {
            $id = (int)($input['target_id'] ?? 0);
            $ok = deleteDiscountTarget($id);
            echo json_encode(['ok' => $ok, 'msg' => $ok ? 'مخاطب حذف شد' : 'خطا']);
        } elseif ($action === 'send_discount') {
            $id = (int)($input['discount_id'] ?? 0);
            $queued = tgSendDiscountToTargets($id);
            echo json_encode(['ok' => $queued > 0, 'queued' => $queued, 'msg' => $queued > 0 ? "{$queued} پیام در صف ارسال قرار گرفت" : 'مخاطب تلگرام فعالی یافت نشد']);
        } else {
            echo json_encode(['ok' => false, 'msg' => 'عملیات نامعتبر']);
        }
        exit;
    }

    http_response_code(405);
    echo json_encode(['ok' => false, 'msg' => 'متد غیرمجاز']);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'msg' => 'خطای سرور']);
    error_log('API discount error: ' . $e->getMessage());
}
