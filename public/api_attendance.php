<?php
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();
require_once __DIR__ . '/../controllers/attendance_controller.php';

header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'GET') {
        $action = $_GET['action'] ?? 'list';
        if ($action === 'list') {
            $records = getAttendanceRecords(
                $_GET['date'] ?? null,
                isset($_GET['employee_id']) ? (int)$_GET['employee_id'] : null,
                $_GET['from'] ?? null,
                $_GET['to'] ?? null
            );
            echo json_encode(['ok' => true, 'data' => $records], JSON_UNESCAPED_UNICODE);
        } elseif ($action === 'item') {
            $id = (int)($_GET['id'] ?? 0);
            $record = getAttendanceRecord($id);
            echo json_encode(['ok' => (bool)$record, 'data' => $record], JSON_UNESCAPED_UNICODE);
        } else {
            echo json_encode(['ok' => false, 'msg' => 'عملیات نامعتبر'], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    if ($method === 'POST') {
        $input = getJsonBody();
        $action = $input['action'] ?? '';

        if ($action === 'create') {
            $errors = validateAttendanceData($input);
            if (!empty($errors)) {
                echo json_encode(['ok' => false, 'msg' => implode(' ', $errors)], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $existing = getAttendanceByEmployeeAndDate((int)$input['employee_id'], $input['attendance_date']);
            if ($existing) {
                echo json_encode(['ok' => false, 'msg' => 'برای این کارمند در این تاریخ قبلاً رکورد ثبت شده است. آن را ویرایش کنید.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $id = createAttendance($input);
            echo json_encode(['ok' => true, 'msg' => 'رکورد حضور ثبت شد', 'id' => $id], JSON_UNESCAPED_UNICODE);
        } elseif ($action === 'update') {
            $id = (int)($input['id'] ?? 0);
            if (!$id) {
                echo json_encode(['ok' => false, 'msg' => 'شناسه نامعتبر'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $errors = validateAttendanceData(array_merge($input, ['employee_id' => $input['employee_id'] ?? (getAttendanceRecord($id)['employee_id'] ?? 0)]));
            if (!empty($errors)) {
                echo json_encode(['ok' => false, 'msg' => implode(' ', $errors)], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $ok = updateAttendance($id, $input);
            echo json_encode(['ok' => $ok, 'msg' => $ok ? 'رکورد حضور بهروزرسانی شد' : 'خطا در بهروزرسانی'], JSON_UNESCAPED_UNICODE);
        } elseif ($action === 'set_status') {
            // ثبت/به‌روزرسانی سریع وضعیت روزانه (بدون خطای تکراری‌بودن رکورد)
            $employeeId = (int)($input['employee_id'] ?? 0);
            $status = $input['status'] ?? '';
            $attDate = trim($input['attendance_date'] ?? date('Y-m-d'));
            if (!$employeeId) {
                echo json_encode(['ok' => false, 'msg' => 'شناسه کارمند نامعتبر'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $dt = DateTime::createFromFormat('Y-m-d', $attDate);
            if (!$dt || $dt->format('Y-m-d') !== $attDate) {
                echo json_encode(['ok' => false, 'msg' => 'تاریخ حضور نامعتبر است.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            if (!in_array($status, ATTENDANCE_STATUSES, true)) {
                echo json_encode(['ok' => false, 'msg' => 'وضعیت حضور نامعتبر است.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $employee = getEmployee($employeeId);
            if (!$employee || !$employee['is_active']) {
                echo json_encode(['ok' => false, 'msg' => 'کارمند انتخاب‌شده یافت نشد یا غیرفعال است.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $id = upsertAttendance(
                $employeeId,
                $attDate,
                trim($input['check_in'] ?? '') ?: null,
                trim($input['check_out'] ?? '') ?: null,
                $status,
                $input['notes'] ?? null
            );
            echo json_encode(['ok' => (bool)$id, 'msg' => 'وضعیت ثبت شد', 'id' => $id], JSON_UNESCAPED_UNICODE);
        } elseif ($action === 'check_in') {
            $id = (int)($input['employee_id'] ?? 0);
            if (!$id) {
                echo json_encode(['ok' => false, 'msg' => 'شناسه کارمند نامعتبر'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $attendanceId = recordCheckIn($id);
            echo json_encode(['ok' => (bool)$attendanceId, 'msg' => $attendanceId ? 'ورود ثبت شد' : 'خطا در ثبت ورود', 'id' => $attendanceId], JSON_UNESCAPED_UNICODE);
        } elseif ($action === 'check_out') {
            $id = (int)($input['employee_id'] ?? 0);
            if (!$id) {
                echo json_encode(['ok' => false, 'msg' => 'شناسه کارمند نامعتبر'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $ok = recordCheckOut($id);
            echo json_encode(['ok' => $ok, 'msg' => $ok ? 'خروج ثبت شد' : 'ابتدا برای امروز ورود ثبت کنید'], JSON_UNESCAPED_UNICODE);
        } elseif ($action === 'delete') {
            $id = (int)($input['id'] ?? 0);
            if (!$id) {
                echo json_encode(['ok' => false, 'msg' => 'شناسه نامعتبر'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $ok = deleteAttendance($id);
            echo json_encode(['ok' => $ok, 'msg' => $ok ? 'رکورد حضور حذف شد' : 'خطا'], JSON_UNESCAPED_UNICODE);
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
    error_log('API attendance error: ' . $e->getMessage());
}