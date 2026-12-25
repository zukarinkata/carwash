<?php
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();
require_once __DIR__ . '/../controllers/inventory_controller.php';

header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'GET') {
        $action = $_GET['action'] ?? 'list';
        if ($action === 'list') {
            $category = $_GET['category'] ?? null;
            $lowStock = isset($_GET['low_stock']);
            $items = getInventoryItems($category, $lowStock);
            echo json_encode(['ok' => true, 'data' => $items]);
        } elseif ($action === 'item') {
            $id = (int)($_GET['id'] ?? 0);
            $item = getInventoryItem($id);
            echo json_encode(['ok' => true, 'data' => $item]);
        } elseif ($action === 'transactions') {
            $id = (int)($_GET['id'] ?? 0);
            $txns = getInventoryTransactions($id);
            echo json_encode(['ok' => true, 'data' => $txns]);
        } elseif ($action === 'categories') {
            $cats = getInventoryCategories();
            echo json_encode(['ok' => true, 'data' => $cats]);
        } else {
            echo json_encode(['ok' => false, 'msg' => 'عملیات نامعتبر']);
        }
        exit;
    }

    if ($method === 'POST') {
        $input = getJsonBody();
        $action = $input['action'] ?? '';

        if ($action === 'create') {
            if (empty($input['name'])) {
                echo json_encode(['ok' => false, 'msg' => 'نام کالا الزامی است']);
                exit;
            }
            $id = createInventoryItem($input);
            echo json_encode(['ok' => true, 'msg' => 'کالا اضافه شد', 'id' => $id]);
        } elseif ($action === 'update') {
            $id = (int)($input['id'] ?? 0);
            if (!$id) { echo json_encode(['ok' => false, 'msg' => 'شناسه نامعتبر']); exit; }
            $ok = updateInventoryItem($id, $input);
            echo json_encode(['ok' => $ok, 'msg' => $ok ? 'بهروزرسانی شد' : 'خطا']);
        } elseif ($action === 'transaction') {
            $id = (int)($input['item_id'] ?? 0);
            $type = $input['type'] ?? '';
            $qty = (float)($input['quantity'] ?? 0);
            if (!$id || !$type || $qty <= 0) {
                echo json_encode(['ok' => false, 'msg' => 'پارامترهای ناقص']);
                exit;
            }
            $txnId = addInventoryTransaction($id, $type, $qty, $input['notes'] ?? null);
            echo json_encode(['ok' => true, 'msg' => 'تراکنش ثبت شد', 'id' => $txnId]);
        } elseif ($action === 'delete') {
            $id = (int)($input['id'] ?? 0);
            $ok = deleteInventoryItem($id);
            echo json_encode(['ok' => $ok, 'msg' => $ok ? 'کالا حذف شد' : 'خطا']);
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
    error_log('API inventory error: ' . $e->getMessage());
}
