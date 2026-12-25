<?php
require_once __DIR__ . '/../includes/auth.php';
requireOperator();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../controllers/appointment_controller.php';

header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'GET') {
        $date = $_GET['date'] ?? date('Y-m-d');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            echo json_encode(['ok' => false, 'msg' => 'فرمت تاریخ نامعتبر']);
            exit;
        }
        $appointments = getAppointments($date);
        echo json_encode(['ok' => true, 'data' => $appointments]);
        exit;
    }

    if ($method === 'POST') {
        $input = getJsonBody();
        $action = $input['action'] ?? '';

        if ($action === 'create') {
            if (empty($input['appointment_date']) || empty($input['appointment_time'])) {
                echo json_encode(['ok' => false, 'msg' => 'تاریخ و ساعت الزامی است']);
                exit;
            }
            $id = createAppointment($input);
            echo json_encode(['ok' => true, 'msg' => 'نوبت ثبت شد', 'id' => $id]);
        } elseif ($action === 'update_status') {
            $id = (int)($input['id'] ?? 0);
            $status = $input['status'] ?? '';
            if (!$id || !$status) {
                echo json_encode(['ok' => false, 'msg' => 'پارامترهای ناقص']);
                exit;
            }
            $ok = updateAppointmentStatus($id, $status);
            if ($ok && in_array($status, ['confirmed', 'canceled'], true)) {
                @require_once __DIR__ . '/../controllers/bot_controller.php';
                if (function_exists('tgNotifyCustomerAppointmentStatus')) {
                    tgNotifyCustomerAppointmentStatus($id, $status);
                }
            }
            echo json_encode(['ok' => $ok, 'msg' => $ok ? 'وضعیت تغییر کرد' : 'خطا']);
        } elseif ($action === 'delete') {
            $id = (int)($input['id'] ?? 0);
            if (!$id) {
                echo json_encode(['ok' => false, 'msg' => 'شناسه نامعتبر']);
                exit;
            }
            $ok = deleteAppointment($id);
            echo json_encode(['ok' => $ok, 'msg' => $ok ? 'نوبت حذف شد' : 'خطا']);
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
    error_log('API appointments error: ' . $e->getMessage());
}
