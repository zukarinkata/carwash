<?php
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();
require_once __DIR__ . '/../controllers/expense_controller.php';

header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'GET') {
        $action = $_GET['action'] ?? 'list';
        if ($action === 'list') {
            $expenses = getExpenses(
                $_GET['category'] ?? null,
                $_GET['from'] ?? null,
                $_GET['to'] ?? null
            );
            echo json_encode(['ok' => true, 'data' => $expenses], JSON_UNESCAPED_UNICODE);
        } elseif ($action === 'item') {
            $id = (int)($_GET['id'] ?? 0);
            $expense = getExpense($id);
            echo json_encode(['ok' => (bool)$expense, 'data' => $expense], JSON_UNESCAPED_UNICODE);
        } elseif ($action === 'categories') {
            echo json_encode(['ok' => true, 'data' => EXPENSE_CATEGORY_LABELS], JSON_UNESCAPED_UNICODE);
        } elseif ($action === 'totals') {
            $from = $_GET['from'] ?? null;
            $to = $_GET['to'] ?? null;
            echo json_encode([
                'ok' => true,
                'data' => [
                    'by_category' => getExpenseTotalsByCategory($from, $to),
                    'total' => getExpenseTotal($from, $to),
                ],
            ], JSON_UNESCAPED_UNICODE);
        } else {
            echo json_encode(['ok' => false, 'msg' => 'عملیات نامعتبر'], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    if ($method === 'POST') {
        $input = getJsonBody();
        $action = $input['action'] ?? '';

        if ($action === 'create') {
            $errors = validateExpenseData($input);
            if (!empty($errors)) {
                echo json_encode(['ok' => false, 'msg' => implode(' ', $errors)], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $id = createExpense($input);
            echo json_encode(['ok' => true, 'msg' => 'هزینه ثبت شد', 'id' => $id], JSON_UNESCAPED_UNICODE);
        } elseif ($action === 'update') {
            $id = (int)($input['id'] ?? 0);
            if (!$id) {
                echo json_encode(['ok' => false, 'msg' => 'شناسه نامعتبر'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $errors = validateExpenseData($input);
            if (!empty($errors)) {
                echo json_encode(['ok' => false, 'msg' => implode(' ', $errors)], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $ok = updateExpense($id, $input);
            echo json_encode(['ok' => $ok, 'msg' => $ok ? 'هزینه بهروزرسانی شد' : 'خطا در بهروزرسانی'], JSON_UNESCAPED_UNICODE);
        } elseif ($action === 'delete') {
            $id = (int)($input['id'] ?? 0);
            if (!$id) {
                echo json_encode(['ok' => false, 'msg' => 'شناسه نامعتبر'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $ok = deleteExpense($id);
            echo json_encode(['ok' => $ok, 'msg' => $ok ? 'هزینه حذف شد' : 'خطا'], JSON_UNESCAPED_UNICODE);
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
    error_log('API expenses error: ' . $e->getMessage());
}