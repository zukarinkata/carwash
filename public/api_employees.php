<?php
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();
require_once __DIR__ . '/../controllers/employee_controller.php';

header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'GET') {
        $action = $_GET['action'] ?? 'list';
        if ($action === 'list') {
            $activeOnly = !isset($_GET['include_inactive']);
            $employees = getEmployees($activeOnly, $_GET['q'] ?? null);
            echo json_encode(['ok' => true, 'data' => $employees], JSON_UNESCAPED_UNICODE);
        } elseif ($action === 'item') {
            $id = (int)($_GET['id'] ?? 0);
            $employee = getEmployee($id);
            echo json_encode(['ok' => (bool)$employee, 'data' => $employee], JSON_UNESCAPED_UNICODE);
        } else {
            echo json_encode(['ok' => false, 'msg' => 'عملیات نامعتبر'], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    if ($method === 'POST') {
        $input = getJsonBody();
        $action = $input['action'] ?? '';

        if ($action === 'create') {
            $errors = validateEmployeeData($input);
            if (!empty($errors)) {
                echo json_encode(['ok' => false, 'msg' => implode(' ', $errors)], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $id = createEmployee($input);
            echo json_encode(['ok' => true, 'msg' => 'کارمند اضافه شد', 'id' => $id], JSON_UNESCAPED_UNICODE);
        } elseif ($action === 'update') {
            // سازگاری با هر دو نام کلید (id / employee_id)
            $id = (int)($input['id'] ?? $input['employee_id'] ?? 0);
            if (!$id) {
                echo json_encode(['ok' => false, 'msg' => 'شناسه کارمند برای ویرایش مشخص نیست. صفحه را دوباره بارگذاری کنید.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $errors = validateEmployeeData($input);
            if (!empty($errors)) {
                echo json_encode(['ok' => false, 'msg' => implode(' ', $errors)], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $ok = updateEmployee($id, $input);
            echo json_encode(['ok' => $ok, 'msg' => $ok ? 'اطلاعات کارمند بهروزرسانی شد' : 'خطا در بهروزرسانی'], JSON_UNESCAPED_UNICODE);
        } elseif ($action === 'delete') {
            // سازگاری با هر دو نام کلید (id / employee_id)
            $id = (int)($input['id'] ?? $input['employee_id'] ?? 0);
            if (!$id) {
                echo json_encode(['ok' => false, 'msg' => 'شناسه کارمند برای غیرفعال‌سازی مشخص نیست. صفحه را دوباره بارگذاری کنید.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $ok = deleteEmployee($id);
            echo json_encode(['ok' => $ok, 'msg' => $ok ? 'کارمند غیرفعال شد' : 'خطا'], JSON_UNESCAPED_UNICODE);
        } else {
            echo json_encode(['ok' => false, 'msg' => 'عملیات نامعتبر'], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    http_response_code(405);
    echo json_encode(['ok' => false, 'msg' => 'متد غیرمجاز'], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'msg' => 'خطای سرور'], JSON_UNESCAPED_UNICODE);
    error_log('API employees error: ' . $e->getMessage());
}