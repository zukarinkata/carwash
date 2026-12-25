<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../controllers/visit_controller.php';
require_once __DIR__ . '/../controllers/discount_controller.php';
require_once __DIR__ . '/../controllers/bot_controller.php';

header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'GET') {
        $visits = getTodayQueue();
        $stats = [
            'waiting' => 0,
            'in_progress' => 0,
            'ready' => 0,
            'delivered' => 0,
            'canceled' => 0,
            'income_today' => 0,
            'total_cost_today' => 0,
            'remaining_today' => 0,
        ];
        foreach ($visits as $visit) {
            $status = $visit['status'] ?? '';
            if (isset($stats[$status])) {
                $stats[$status]++;
            }
            $stats['total_cost_today'] += (int)($visit['total_cost'] ?? 0);
            $stats['income_today'] += (int)($visit['paid_amount'] ?? 0);
        }
        $stats['remaining_today'] = max(0, $stats['total_cost_today'] - $stats['income_today']);

        echo json_encode(['ok' => true, 'data' => $visits, 'stats' => $stats]);
        exit;
    }

    if ($method === 'POST') {
        $input = getJsonBody();
        $visit_id = (int)($input['visit_id'] ?? 0);
        $action   = $input['action'] ?? '';

        if (!$visit_id || !$action) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'msg' => 'پارامترهای ناقص']);
            exit;
        }

        // تعریف عملیات‌های مجاز برای هر نقش
        $operatorActions   = ['pay', 'pay_split', 'add_service', 'edit_service', 'edit_visit', 'set_price', 'delete', 'to_waiting', 'to_in_progress', 'to_ready', 'to_delivered', 'to_canceled'];
        $publicActions     = ['get'];

        // بررسی دسترسی بر اساس action
        if (!in_array($action, array_merge($operatorActions, $publicActions))) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'msg' => 'عملیات نامعتبر']);
            exit;
        }
        if (in_array($action, $operatorActions) && !isOperator()) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msg' => 'دسترسی غیرمجاز']);
            exit;
        }

        // نقشه وضعیت‌ها
        $statusMap = [
            'to_in_progress' => 'in_progress',
            'to_waiting'     => 'waiting',
            'to_ready'       => 'ready',
            'to_delivered'   => 'delivered',
            'to_canceled'    => 'canceled',
        ];

        // اجرای عملیات
        if ($action === 'add_service') {
            $service_ids = $input['service_ids'] ?? [];
            if (empty($service_ids)) {
                echo json_encode(['ok' => false, 'msg' => 'حداقل یک سرویس انتخاب کنید']);
                exit;
            }
            $visit = getVisitById($visit_id);
            if (!$visit) {
                echo json_encode(['ok' => false, 'msg' => 'مراجعه یافت نشد']);
                exit;
            }
            $visitTypeGroup = $visit['type_group'] ?? 'passenger_domestic';
            $visitTierId = $visit['tier_id'] ?? null;
            $added_cost = 0;
            foreach ($service_ids as $sid) {
                $sid = (int)$sid;
                $stmtS = $pdo->prepare('SELECT service_name FROM services WHERE service_id = ?');
                $stmtS->execute([$sid]);
                $name = $stmtS->fetchColumn();
                if ($name) {
                    $price = getServicePrice($name, $visitTypeGroup, $visitTierId);
                    $pdo->prepare('INSERT INTO visit_services (visit_id, service_id, final_price) VALUES (?, ?, ?)')
                         ->execute([$visit_id, $sid, $price]);
                    $added_cost += $price;
                }
            }
            $new_total = (int)$visit['total_cost'] + $added_cost;
            $pdo->prepare('UPDATE car_visits SET total_cost = ? WHERE visit_id = ?')->execute([$new_total, $visit_id]);
            echo json_encode(['ok' => true, 'msg' => 'سرویس اضافه شد', 'new_total' => $new_total]);
        } elseif ($action === 'pay') {
            $paid_amount    = isset($input['paid_amount']) ? (int)$input['paid_amount'] : 0;
            $payment_method = $input['payment_method'] ?? 'cash';
            $reference_number = $input['reference_number'] ?? null;
            $ok = addVisitPayment($visit_id, $paid_amount, $payment_method, $reference_number);
            echo json_encode(['ok' => $ok, 'msg' => $ok ? 'پرداخت ثبت شد' : 'خطا در ثبت پرداخت']);
        } elseif ($action === 'pay_split') {
            $paid_amount = isset($input['paid_amount']) ? (int)$input['paid_amount'] : 0;
            $discount_amount = isset($input['discount_amount']) ? max(0, (int)$input['discount_amount']) : 0;
            $discount_id = isset($input['discount_id']) ? (int)$input['discount_id'] : 0;
            $discount_code = trim((string)($input['discount_code'] ?? ''));
            $payment_method = $input['payment_method'] ?? 'cash';
            $reference_number = $input['reference_number'] ?? null;
            $visitForPayment = getVisitById($visit_id);
            if (!$visitForPayment) {
                echo json_encode(['ok' => false, 'msg' => 'مراجعه یافت نشد']);
                exit;
            }

            if ($discount_amount > 0) {
                if ($discount_code === '') {
                    echo json_encode(['ok' => false, 'msg' => 'کد تخفیف برای اعمال تخفیف الزامی است']);
                    exit;
                }
                $validatedDiscount = validateDiscount(
                    $discount_code,
                    (int)$visitForPayment['total_cost'],
                    (int)($visitForPayment['car_id'] ?? 0),
                    $visitForPayment['phone_number'] ?? null
                );
                if (!$validatedDiscount || empty($validatedDiscount['valid'])) {
                    echo json_encode(['ok' => false, 'msg' => $validatedDiscount['msg'] ?? 'کد تخفیف معتبر نیست']);
                    exit;
                }
                if ((int)$validatedDiscount['amount'] !== $discount_amount) {
                    echo json_encode(['ok' => false, 'msg' => 'مبلغ تخفیف نامعتبر است. کد را دوباره اعمال کنید.']);
                    exit;
                }
                $newTotal = max(0, (int)$visitForPayment['total_cost'] - $discount_amount);
                $note = 'تخفیف اعمال‌شده: ' . number_format($discount_amount) . ' تومان';
                $stmtDiscount = $pdo->prepare('UPDATE car_visits SET total_cost = ?, notes = CASE WHEN notes IS NULL OR notes = "" THEN ? ELSE CONCAT(notes, " | ", ?) END WHERE visit_id = ?');
                $stmtDiscount->execute([$newTotal, $note, $note, $visit_id]);
                applyDiscount((int)($validatedDiscount['discount_id'] ?? $discount_id));
                tgNotifyDiscountApplied($visit_id, $discount_code, $discount_amount, $newTotal);
            }

            $result = addVisitSplitPayment($visit_id, $paid_amount, $payment_method, $reference_number);
            echo json_encode($result);
        } elseif ($action === 'edit_service') {
            $service_type = $input['service_type'] ?? '';
            if (empty($service_type)) {
                echo json_encode(['ok' => false, 'msg' => 'نوع سرویس نمی‌تواند خالی باشد']);
                exit;
            }
            $visit = getVisitById($visit_id);
            if (!$visit) {
                echo json_encode(['ok' => false, 'msg' => 'مراجعه یافت نشد']);
                exit;
            }
            $total_cost = calculateServiceCost($service_type, $visit['type_group'] ?? 'passenger_domestic', $visit['tier_id'] ?? null);
            $ok = updateVisitService($visit_id, $service_type, $total_cost);
            echo json_encode(['ok' => $ok, 'msg' => $ok ? 'سرویس به‌روزرسانی شد' : 'خطا در ویرایش']);
        } elseif ($action === 'edit_visit') {
            $total_cost = isset($input['total_cost']) ? (int)$input['total_cost'] : null;
            $paid_amount = isset($input['paid_amount']) ? (int)$input['paid_amount'] : null;
            $payment_method = $input['payment_method'] ?? null;
            $notes = $input['notes'] ?? null;
            $service_type = $input['service_type'] ?? null;
            $eta = $input['estimated_completion_time'] ?? null;

            $sql = 'UPDATE car_visits SET';
            $sets = [];
            $params = [];
            if ($total_cost !== null) { $sets[] = 'total_cost = :cost'; $params['cost'] = $total_cost; }
            if ($notes !== null) { $sets[] = 'notes = :notes'; $params['notes'] = $notes; }
            if ($eta !== null) {
                $eta = trim((string)$eta);
                if ($eta !== '') {
                    $eta = str_replace('T', ' ', $eta);
                    $sets[] = 'estimated_completion_time = :eta';
                    $params['eta'] = $eta;
                } else {
                    $sets[] = 'estimated_completion_time = NULL';
                }
            }
            if (!empty($sets)) {
                $sql .= ' ' . implode(', ', $sets) . ' WHERE visit_id = :id';
                $params['id'] = $visit_id;
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
            }

            if ($paid_amount !== null && $paid_amount > 0 && $payment_method) {
                addVisitPayment($visit_id, $paid_amount, $payment_method);
            }

            // بروزرسانی سرویس‌ها
            if ($service_type !== null) {
                $visit = getVisitById($visit_id);
                $visitTypeGroup = $visit['type_group'] ?? 'passenger_domestic';
                $visitTierId = $visit['tier_id'] ?? null;
                $pdo->prepare('DELETE FROM visit_services WHERE visit_id = ?')->execute([$visit_id]);
                $names = array_filter(array_map('trim', explode(':', $service_type)));
                foreach ($names as $name) {
                    $stmtS = $pdo->prepare('SELECT service_id FROM services WHERE service_name = ?');
                    $stmtS->execute([$name]);
                    $sid = $stmtS->fetchColumn();
                    if ($sid) {
                        $price = getServicePrice($name, $visitTypeGroup, $visitTierId);
                        $pdo->prepare('INSERT INTO visit_services (visit_id, service_id, final_price) VALUES (?, ?, ?)')->execute([$visit_id, $sid, $price]);
                    }
                }
            }

            echo json_encode(['ok' => true, 'msg' => 'مراجعه ویرایش شد']);
        } elseif ($action === 'set_price') {
            // ثبت قیمت نهایی خدمات قیمت‌دستی (مانند صافکاری و نقاشی) پس از انجام کار
            $servicePrices = $input['service_prices'] ?? [];
            if (!is_array($servicePrices) || empty($servicePrices)) {
                echo json_encode(['ok' => false, 'msg' => 'قیمت‌های سرویس ارسال نشده است']);
                exit;
            }

            $visit = getVisitById($visit_id);
            if (!$visit) {
                echo json_encode(['ok' => false, 'msg' => 'مراجعه یافت نشد']);
                exit;
            }

            $anyUpdated = false;
            foreach ($servicePrices as $sid => $price) {
                $sid = (int)$sid;
                $price = (int)normalizeNumericInput($price ?? '');
                if ($sid <= 0 || $price < 0) {
                    echo json_encode(['ok' => false, 'msg' => 'قیمت واردشده نامعتبر است']);
                    exit;
                }
                // فقط سرویس‌های خود این مراجعه ویرایش شوند
                $stmtCheck = $pdo->prepare('SELECT 1 FROM visit_services WHERE visit_id = ? AND service_id = ?');
                $stmtCheck->execute([$visit_id, $sid]);
                if (!$stmtCheck->fetchColumn()) continue;

                $stmtUpd = $pdo->prepare('UPDATE visit_services SET final_price = ? WHERE visit_id = ? AND service_id = ?');
                $stmtUpd->execute([$price, $visit_id, $sid]);
                $anyUpdated = true;
            }

            if (!$anyUpdated) {
                echo json_encode(['ok' => false, 'msg' => 'هیچ سرویس قابل ویرایشی یافت نشد']);
                exit;
            }

            // محاسبه مجدد جمع کل فاکتور
            $stmtTotal = $pdo->prepare('SELECT COALESCE(SUM(final_price),0) FROM visit_services WHERE visit_id = ?');
            $stmtTotal->execute([$visit_id]);
            $newTotal = (int)$stmtTotal->fetchColumn();
            $pdo->prepare('UPDATE car_visits SET total_cost = ? WHERE visit_id = ?')->execute([$newTotal, $visit_id]);

            // همگام نگه‌داشتن وضعیت پرداخت نسبت به جمع جدید
            $stmtPaid = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM visit_payments WHERE visit_id = ?');
            $stmtPaid->execute([$visit_id]);
            $paidSum = (int)$stmtPaid->fetchColumn();
            if ($newTotal > 0 && $paidSum >= $newTotal) {
                $pdo->prepare('UPDATE car_visits SET payment_status = "paid" WHERE visit_id = ?')->execute([$visit_id]);
            } elseif ($paidSum > 0 && $paidSum < $newTotal) {
                $pdo->prepare('UPDATE car_visits SET payment_status = "partial" WHERE visit_id = ?')->execute([$visit_id]);
            }

            echo json_encode(['ok' => true, 'msg' => 'قیمت نهایی ثبت و فاکتور به‌روزرسانی شد', 'new_total' => $newTotal]);
        } elseif ($action === 'delete') {
            $ok = deleteVisit($visit_id);
            echo json_encode(['ok' => $ok, 'msg' => $ok ? 'مراجعه حذف شد' : 'خطا در حذف']);
        } elseif ($action === 'get') {
            $visit = getVisitById($visit_id);
            if ($visit) {
                echo json_encode(['ok' => true, 'visit' => $visit]);
            } else {
                echo json_encode(['ok' => false, 'msg' => 'یافت نشد']);
            }
        } elseif (isset($statusMap[$action])) {
            $ok = updateVisitStatus($visit_id, $statusMap[$action]);
            echo json_encode(['ok' => $ok, 'msg' => $ok ? 'وضعیت تغییر کرد' : 'خطا در تغییر وضعیت']);

            if ($ok && $statusMap[$action] === 'ready') {
                if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
                ignore_user_abort(true);
                sendReadySMSAsync($visit_id);
            }
        }
        exit;
    }

    http_response_code(405);
    echo json_encode(['ok' => false, 'msg' => 'متد غیرمجاز']);
} catch (Throwable $e) {
    http_response_code(500);
    error_log('API queue error: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
    echo json_encode(['ok' => false, 'msg' => 'خطای سرور در پردازش درخواست.']);
}
