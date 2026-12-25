<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/sms.php';
require_once __DIR__ . '/../includes/jdf.php';
require_once __DIR__ . '/../controllers/audit_controller.php';
require_once __DIR__ . '/../controllers/bot_controller.php';

// ================================================================
// توابع جدید (نسخه ارتقا یافته)
// ================================================================

/**
 * ایجاد مراجعه جدید با پشتیبانی از لاین، خدمات تفکیکی و ETA پویا
 */
function createVisit(array $data): int {
    global $pdo;
    $pdo->beginTransaction();
    try {
        $today = date('Y-m-d');
        $lane = isset($data['lane_number']) ? (int)$data['lane_number'] : 1;

        // ۱. محاسبه پوزیشن در صف بر اساس لاین
        $stmt = $pdo->prepare('SELECT COALESCE(MAX(queue_position),0) AS max_pos FROM car_visits WHERE DATE(visit_date) = ? AND lane_number = ?');
        $stmt->execute([$today, $lane]);
        $nextPos = (int)($stmt->fetch()['max_pos'] ?? 0) + 1;

        // ۲. درج رکورد اصلی مراجعه
        $sql = 'INSERT INTO car_visits (car_id, lane_number, status, queue_position, payment_status, notes) 
                VALUES (:car_id, :lane_number, "waiting", :queue_position, "unpaid", :notes)';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            'car_id' => $data['car_id'],
            'lane_number' => $lane,
            'queue_position' => $nextPos,
            'notes' => $data['notes'] ?? null
        ]);
        $visit_id = (int)$pdo->lastInsertId();

        // ۳. استخراج اطلاعات گروه و تیپ خودرو جهت محاسبه دقیق قیمت
        $stmtCar = $pdo->prepare('SELECT c.type_group, c.tier_id FROM cars c WHERE c.car_id = ?');
        $stmtCar->execute([$data['car_id']]);
        $carInfo = $stmtCar->fetch();
        $typeGroup = $carInfo['type_group'] ?? 'passenger_domestic';
        $tierId = $carInfo['tier_id'] ?? null;

        $totalCost = 0;
        $totalDuration = 0;

        // ۴. افزودن خدمات به جدول تفکیکی visit_services
        $serviceIds = $data['services'] ?? [];
        // اگر service_ids پاس داده نشده، از service_type نام‌ها تبدیل کن
        if (empty($serviceIds) && !empty($data['service_type'])) {
            $names = array_filter(array_map('trim', explode(':', $data['service_type'])));
            foreach ($names as $name) {
                $stmtName = $pdo->prepare('SELECT service_id FROM services WHERE service_name = ?');
                $stmtName->execute([$name]);
                $sid = $stmtName->fetchColumn();
                if ($sid) $serviceIds[] = (int)$sid;
            }
        }
        $forceFreeService = !empty($data['force_free_service']);

        // قیمت‌های دستی اعلام‌شده توسط اپراتور (برای خدمات توافقی مانند صافکاری و نقاشی)
        // قالب: service_prices => [service_id => قیمت]
        $manualPrices = [];
        if (!empty($data['service_prices']) && is_array($data['service_prices'])) {
            foreach ($data['service_prices'] as $sid => $p) {
                $sid = (int)$sid;
                if ($sid > 0 && is_numeric($p) && (float)$p >= 0) {
                    $manualPrices[$sid] = (int)$p;
                }
            }
        }

        // تعداد روزهای لازم برای خدمات چندروزه (مانند صافکاری و نقاشی)
        // قالب: service_days => [service_id => روز]
        $serviceDays = [];
        if (!empty($data['service_days']) && is_array($data['service_days'])) {
            foreach ($data['service_days'] as $sid => $d) {
                $sid = (int)$sid;
                $d = (int)$d;
                if ($sid > 0 && $d > 0 && $d <= 60) {
                    $serviceDays[$sid] = $d;
                }
            }
        }
        $totalDays = 0;
        // فقط روزهای سرویس‌های انتخاب‌شده ملاک است (نه همه فیلدهای فرم)
        if ($serviceDays && !empty($serviceIds)) {
            foreach ($serviceIds as $sid) {
                $sid = (int)$sid;
                if (isset($serviceDays[$sid]) && $serviceDays[$sid] > $totalDays) {
                    $totalDays = $serviceDays[$sid];
                }
            }
        }

        if (!empty($serviceIds)) {
            foreach ($serviceIds as $service_id) {
                // دریافت نام خدمت و نیاز به قیمت دستی
                $stmtSrvName = $pdo->prepare('SELECT service_name, standard_duration_minutes, requires_manual_price FROM services WHERE service_id = ?');
                $stmtSrvName->execute([$service_id]);
                $srvInfo = $stmtSrvName->fetch();
                $serviceName = $srvInfo['service_name'] ?? '';
                $duration = (int)($srvInfo['standard_duration_minutes'] ?? 15);
                $requiresManual = !empty($srvInfo['requires_manual_price']);

                // محاسبه قیمت با توجه به تنظیمات قیمت‌گذاری
                $finalPrice = $forceFreeService ? 0 : getServicePrice($serviceName, $typeGroup, $tierId);

                // اگر اپراتور برای این خدمت قیمت دستی اعلام کرده باشد، همان مبلغ ملاک است
                if (!$forceFreeService && array_key_exists($service_id, $manualPrices)) {
                    $finalPrice = $manualPrices[$service_id];
                } elseif ($requiresManual && !$forceFreeService) {
                    // خدمات قیمت‌دستی بدون قیمت اعلامی (مانند صافکاری و نقاشی):
                    // قیمت قابل پیش‌بینی نیست؛ بعد از انجام کار توسط اپراتور اعلام می‌شود.
                    $finalPrice = 0;
                }

                $totalCost += $finalPrice;
                $totalDuration += $duration;

                $stmtIns = $pdo->prepare('INSERT INTO visit_services (visit_id, service_id, final_price) VALUES (?, ?, ?)');
                $stmtIns->execute([$visit_id, $service_id, $finalPrice]);
            }
        }

        // ۵. محاسبه زمان اتمام تخمینی پویا بر اساس مجموع زمان خودروهای در حال انتظار در این لاین
        $stmtLaneTime = $pdo->prepare('SELECT COALESCE(SUM(s.standard_duration_minutes), 0) AS active_minutes 
             FROM car_visits v 
             JOIN visit_services vs ON v.visit_id = vs.visit_id 
             JOIN services s ON vs.service_id = s.service_id 
             WHERE v.lane_number = ? AND v.status IN ("waiting", "in_progress") AND v.visit_id < ? AND DATE(v.visit_date) = ?');
        $stmtLaneTime->execute([$lane, $visit_id, $today]);
        $waitingMinutes = (int)$stmtLaneTime->fetch()['active_minutes'];
        
        $minutesToWait = $waitingMinutes + $totalDuration;
        // اگر خدمت چندروزه باشد، زمان اتمام به تعداد روزهای لازم اضافه می‌شود
        $estimatedTime = !empty($data['estimated_completion_time'])
            ? $data['estimated_completion_time']
            : date('Y-m-d H:i:s', time() + $minutesToWait * 60 + $totalDays * 86400);

        // ۶. به‌روزرسانی نهایی رکورد مراجعه با مبلغ کل فاکتور و ETA
        $stmtUpdate = $pdo->prepare('UPDATE car_visits SET total_cost = ?, estimated_completion_time = ? WHERE visit_id = ?');
        $stmtUpdate->execute([$totalCost, $estimatedTime, $visit_id]);

        $pdo->commit();
        
        logAudit('create', 'visit', $visit_id, null, ['car_id' => $data['car_id'], 'total_cost' => $totalCost]);
        
        // ارسال پیامک ورود به صف (بهصورت ناهمگام)
        sendWelcomeSMSAsync($visit_id);

        // اطلاع‌رسانی تلگرام: ثبت در صف (waiting)
        tgNotifyVisitStatus($visit_id, 'waiting');

        return $visit_id;
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("Error creating visit: " . $e->getMessage());
        throw $e;
    }
}

/**
 * ثبت تراکنش مالی چندگانه (نقد، پوز، کیف پول، کارت به کارت)
 */
function addVisitPayment(int $visit_id, int $amount, string $method, ?string $ref_num = null): bool {
    global $pdo;
    $pdo->beginTransaction();
    try {
        // بررسی وضعیت و کل مبلغ فاکتور
        $stmt = $pdo->prepare('SELECT car_id, total_cost FROM car_visits WHERE visit_id = ?');
        $stmt->execute([$visit_id]);
        $visit = $stmt->fetch();
        if (!$visit) { $pdo->rollBack(); return false; }
        $car_id = (int)$visit['car_id'];

        // اگر نوع پرداخت از کیف پول مشتری باشد، موجودی بررسی و کسر شود + سند ثبت می‌شود
        if ($method === 'wallet') {
            $stmtWallet = $pdo->prepare('SELECT wallet_balance FROM cars WHERE car_id = ? FOR UPDATE');
            $stmtWallet->execute([$car_id]);
            $carRow = $stmtWallet->fetch();
            $balance = (int)($carRow['wallet_balance'] ?? 0);
            if ($balance < $amount) {
                throw new Exception("موجودی کیف پول مشتری برای این تراکنش کافی نیست.");
            }
            $newBalance = $balance - $amount;
            $stmtDed = $pdo->prepare('UPDATE cars SET wallet_balance = ? WHERE car_id = ?');
            $stmtDed->execute([$newBalance, $car_id]);

            // ثبت سند کسر کیف پول
            $stmtWt = $pdo->prepare('INSERT INTO wallet_transactions
                (car_id, amount, type, reason, visit_id, balance_after, notes)
                VALUES (?, ?, "debit", "payment", ?, ?, ?)');
            $stmtWt->execute([$car_id, $amount, $visit_id, $newBalance, 'پرداخت مراجعه #' . $visit_id]);
        }

        // ثبت سند در جدول ریز پرداخت‌ها
        $stmtPay = $pdo->prepare('INSERT INTO visit_payments (visit_id, amount, payment_method, reference_number) VALUES (?, ?, ?, ?)');
        $stmtPay->execute([$visit_id, $amount, $method, $ref_num]);

        // محاسبه مجموع دریافتی‌ها
        $stmtTotalPaid = $pdo->prepare('SELECT SUM(amount) AS paid FROM visit_payments WHERE visit_id = ?');
        $stmtTotalPaid->execute([$visit_id]);
        $totalPaid = (int)$stmtTotalPaid->fetch()['paid'];

        // تعیین وضعیت جدید پرداخت
        $newPaymentStatus = 'unpaid';
        if ($totalPaid >= $visit['total_cost']) {
            $newPaymentStatus = 'paid';
        } elseif ($totalPaid > 0) {
            $newPaymentStatus = 'partial';
        }

        $stmtStatus = $pdo->prepare('UPDATE car_visits SET payment_status = ? WHERE visit_id = ?');
        $stmtStatus->execute([$newPaymentStatus, $visit_id]);

        $pdo->commit();

        // اطلاع‌رسانی تلگرام به مدیران: پرداخت جدید ثبت شد
        tgNotifyAdminsPayment($visit_id, $amount, $method);

        return true;
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("Payment failure: " . $e->getMessage());
        return false;
    }
}

/**
 * ثبت پرداخت با اولویت کسر خودکار از کیف پول و سپس روش پرداخت دیگر.
 */
function addVisitSplitPayment(int $visit_id, int $externalAmount, string $externalMethod, ?string $refNum = null): array {
    global $pdo;

    $allowedMethods = ['cash', 'POS', 'C2C'];
    if ($externalAmount < 0 || !in_array($externalMethod, $allowedMethods, true)) {
        return ['ok' => false, 'msg' => 'اطلاعات روش پرداخت نامعتبر است'];
    }

    $pdo->beginTransaction();
    try {
        $stmtVisit = $pdo->prepare('SELECT car_id, total_cost FROM car_visits WHERE visit_id = ? FOR UPDATE');
        $stmtVisit->execute([$visit_id]);
        $visit = $stmtVisit->fetch();
        if (!$visit) {
            throw new Exception('مراجعه یافت نشد');
        }

        $stmtPaid = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM visit_payments WHERE visit_id = ?');
        $stmtPaid->execute([$visit_id]);
        $remaining = max(0, (int)$visit['total_cost'] - (int)$stmtPaid->fetchColumn());
        if ($remaining === 0) {
            throw new Exception('این فاکتور قبلاً تسویه شده است');
        }

        $carId = (int)$visit['car_id'];
        $stmtWallet = $pdo->prepare('SELECT wallet_balance FROM cars WHERE car_id = ? FOR UPDATE');
        $stmtWallet->execute([$carId]);
        $car = $stmtWallet->fetch();
        if (!$car) {
            throw new Exception('خودروی مشتری یافت نشد');
        }

        $walletAmount = min((int)$car['wallet_balance'], $remaining);
        $remainingAfterWallet = $remaining - $walletAmount;
        if ($externalAmount > $remainingAfterWallet) {
            throw new Exception('مبلغ پرداختی از مانده فاکتور بیشتر است');
        }
        if ($walletAmount === 0 && $externalAmount === 0) {
            throw new Exception('مبلغ پرداختی را وارد کنید');
        }

        if ($walletAmount > 0) {
            $newBalance = (int)$car['wallet_balance'] - $walletAmount;
            $pdo->prepare('UPDATE cars SET wallet_balance = ? WHERE car_id = ?')->execute([$newBalance, $carId]);
            $pdo->prepare('INSERT INTO wallet_transactions
                (car_id, amount, type, reason, visit_id, balance_after, notes)
                VALUES (?, ?, "debit", "payment", ?, ?, ?)')
                ->execute([$carId, $walletAmount, $visit_id, $newBalance, 'پرداخت مراجعه #' . $visit_id]);
            $pdo->prepare('INSERT INTO visit_payments (visit_id, amount, payment_method, reference_number) VALUES (?, ?, "wallet", NULL)')
                ->execute([$visit_id, $walletAmount]);
        }

        if ($externalAmount > 0) {
            $pdo->prepare('INSERT INTO visit_payments (visit_id, amount, payment_method, reference_number) VALUES (?, ?, ?, ?)')
                ->execute([$visit_id, $externalAmount, $externalMethod, $refNum]);
        }

        // Recalculate after inserting both payment records while holding the visit lock.
        $stmtPaid->execute([$visit_id]);
        $newTotalPaid = (int)$stmtPaid->fetchColumn();
        $paymentStatus = $newTotalPaid >= (int)$visit['total_cost'] ? 'paid' : 'partial';
        $pdo->prepare('UPDATE car_visits SET payment_status = ? WHERE visit_id = ?')->execute([$paymentStatus, $visit_id]);

        $pdo->commit();

        if ($walletAmount > 0) {
            tgNotifyAdminsPayment($visit_id, $walletAmount, 'wallet');
        }
        if ($externalAmount > 0) {
            tgNotifyAdminsPayment($visit_id, $externalAmount, $externalMethod);
        }

        return ['ok' => true, 'msg' => 'پرداخت ثبت شد', 'wallet_amount' => $walletAmount, 'external_amount' => $externalAmount];
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log('Split payment failure: ' . $e->getMessage());
        return ['ok' => false, 'msg' => $e->getMessage()];
    }
}

/**
 * تغییر سریع وضعیت فاز کاری یک ماشین در صف
 */
function updateVisitStatus(int $visit_id, string $status): bool {
    global $pdo;
    $allowed = ['waiting', 'in_progress', 'ready', 'delivered', 'canceled'];
    if (!in_array($status, $allowed, true)) return false;

    // گرفتن وضعیت قبلی برای جلوگیری از اطلاع‌رسانی تکراری در صورت عدم تغییر
    $oldStatus = null;
    $stmtOld = $pdo->prepare('SELECT status FROM car_visits WHERE visit_id = ?');
    $stmtOld->execute([$visit_id]);
    $oldRow = $stmtOld->fetch();
    if ($oldRow) {
        $oldStatus = $oldRow['status'];
    }

    $actualTime = null;
    if ($status === 'ready' || $status === 'delivered') {
        $actualTime = date('Y-m-d H:i:s');
    }

    // اگر لغو می‌شود و قبلاً پرداختی صورت گرفته، پول را برگشت بزن
    if ($status === 'canceled') {
        refundVisitOnCancel($visit_id);
    }

    $sql = 'UPDATE car_visits SET status = :status';
    if ($actualTime) $sql .= ', actual_completion_time = :actual_time';
    $sql .= ' WHERE visit_id = :id';

    $params = ['status' => $status, 'id' => $visit_id];
    if ($actualTime) $params['actual_time'] = $actualTime;

    $stmt = $pdo->prepare($sql);
    $ok = $stmt->execute($params);

    // اطلاع‌رسانی تلگرام به مشتری در صورت تغییر واقعی وضعیت
    if ($ok) {
        tgNotifyVisitStatus($visit_id, $status, $oldStatus);
    }

    return $ok;
}

/**
 * برگشت تمام پرداخت‌های یک مراجعه هنگام لغو
 * - پرداخت‌های کیف پول به موجودی مشتری برمی‌گردد و سند بازگشت ثبت می‌شود
 * - پرداخت‌های نقد/پوز/کارت‌به‌کارت صرفاً وضعیت ثبت می‌شود (بازگشت دستی)
 * - وضعیت پرداخت مراجعه به "unpaid" تغییر می‌کند
 */
function refundVisitOnCancel(int $visit_id): void {
    global $pdo;

    $stmt = $pdo->prepare('SELECT car_id FROM car_visits WHERE visit_id = ?');
    $stmt->execute([$visit_id]);
    $car_id = (int)$stmt->fetchColumn();
    if (!$car_id) return;

    $stmt = $pdo->prepare('SELECT payment_method, SUM(amount) AS total
                           FROM visit_payments WHERE visit_id = ? GROUP BY payment_method');
    $stmt->execute([$visit_id]);
    $refunds = $stmt->fetchAll();

    foreach ($refunds as $r) {
        if ($r['payment_method'] === 'wallet' && (int)$r['total'] > 0) {
            require_once __DIR__ . '/settlement_controller.php';
            topUpWallet($car_id, (int)$r['total'], 'بازگشت وجه - لغو مراجعه #' . $visit_id, null, null);
        }
    }
    // ثبت یادداشت بازگشت برای روش‌های غیر کیف پول (نقد/پوز/C2C) - تسویه دستی لازماست
    $stmt = $pdo->prepare('SELECT payment_method, SUM(amount) AS t FROM visit_payments
                           WHERE visit_id = ? AND payment_method <> "wallet" GROUP BY payment_method');
    $stmt->execute([$visit_id]);
    $nonWallet = $stmt->fetchAll();
    if (!empty($nonWallet)) {
        $note = 'بازگشت وجه دستی لازم برای: ';
        foreach ($nonWallet as $nw) {
            $note .= $nw['payment_method'] . '=' . $nw['t'] . '؛ ';
        }
        $stmt = $pdo->prepare('UPDATE car_visits SET notes = CASE WHEN notes IS NULL OR notes = "" THEN :n ELSE CONCAT(notes, " | ", :n2) END WHERE visit_id = :id');
        $stmt->execute([':n' => $note, ':n2' => $note, ':id' => $visit_id]);
    }

    // وضعیت پرداخت مراجعه به "unpaid" تغییر می‌کند (پرداخت‌ها برگشت خورده‌اند)
    $stmt = $pdo->prepare('UPDATE car_visits SET payment_status = "unpaid" WHERE visit_id = ?');
    $stmt->execute([$visit_id]);
}

// ================================================================
// توابع کمکی برای پیامک‌های ناهمگام (همانند نسخه قدیمی)
// ================================================================

function sendWelcomeSMSAsync(int $visit_id): void {
    // دریافت اطلاعات خودرو و مراجعه برای ارسال پیامک
    $visit = getVisitById($visit_id);
    if ($visit && !empty($visit['phone_number'])) {
        $entryTime = date('H:i', strtotime($visit['visit_date']));
        $estimatedTime = $visit['estimated_completion_time'] ? date('H:i', strtotime($visit['estimated_completion_time'])) : null;
        sendWelcomeSms($visit, $entryTime, $estimatedTime);
    }
}

function sendReadySMSAsync(int $visit_id): void {
    $visit = getVisitById($visit_id);
    if ($visit && !empty($visit['phone_number'])) {
        sendReadySms($visit);
    }
}

// ================================================================
// توابع قدیمی (برای سازگاری با صفحات دیگر)
// ================================================================

/**
 * دریافت جزئیات سرویس‌های یک مراجعه (شناسه، نام، قیمت نهایی، نیاز به قیمت دستی)
 */
function getVisitServicesDetail(int $visit_id): array {
    global $pdo;
    $stmt = $pdo->prepare('SELECT s.service_id, s.service_name, vs.final_price, s.requires_manual_price, s.category,
                                  COALESCE(s.standard_duration_minutes, 15) AS standard_duration_minutes
                           FROM visit_services vs
                           JOIN services s ON vs.service_id = s.service_id
                           WHERE vs.visit_id = ?');
    $stmt->execute([$visit_id]);
    return $stmt->fetchAll();
}

/**
 * دریافت یک مراجعه با شناسه
 */
function getVisitById(int $visit_id) {
    global $pdo;
    $sql = 'SELECT v.*, c.plate_number, c.model, c.color, c.owner_name, c.phone_number, c.type_group, c.tier_id, c.wallet_balance, t.name AS tier_name, t.multiplier AS tier_multiplier,
            (SELECT GROUP_CONCAT(s.service_name SEPARATOR " + ") FROM visit_services vs JOIN services s ON vs.service_id = s.service_id WHERE vs.visit_id = v.visit_id) as services_list,
            COALESCE((SELECT SUM(vp.amount) FROM visit_payments vp WHERE vp.visit_id = v.visit_id), 0) as paid_amount
            FROM car_visits v
            JOIN cars c ON v.car_id = c.car_id
            LEFT JOIN tiers t ON c.tier_id = t.tier_id
            WHERE v.visit_id = ?';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$visit_id]);
    $visit = $stmt->fetch();
    if ($visit) {
        $visit['visit_date_shamsi'] = jdate('Y/m/d H:i:s', strtotime($visit['visit_date']));
        if ($visit['estimated_completion_time']) {
            $visit['estimated_completion_time_shamsi'] = jdate('Y/m/d H:i', strtotime($visit['estimated_completion_time']));
        }
        if ($visit['actual_completion_time']) {
            $visit['actual_completion_time_shamsi'] = jdate('Y/m/d H:i', strtotime($visit['actual_completion_time']));
        }
        // جزئیات سرویس‌ها (برای قیمت‌های پس از انجام مانند صافکاری و نقاشی)
        $visit['services_detail'] = getVisitServicesDetail($visit_id);
    }
    return $visit;
}

/**
 * دریافت صف امروز
 */
function getTodayQueue(): array {
    global $pdo;
    $today = date('Y-m-d');
    $stmt = $pdo->prepare('SELECT v.*, c.plate_number, c.model, c.color, c.owner_name, c.phone_number, c.type_group, c.tier_id, c.wallet_balance,
                           (SELECT GROUP_CONCAT(s.service_name SEPARATOR " + ") FROM visit_services vs JOIN services s ON vs.service_id = s.service_id WHERE vs.visit_id = v.visit_id) as services_list,
                           COALESCE((SELECT SUM(vp.amount) FROM visit_payments vp WHERE vp.visit_id = v.visit_id), 0) as paid_amount
                           FROM car_visits v
                           JOIN cars c ON v.car_id = c.car_id
                           WHERE DATE(v.visit_date) = ? OR (v.status IN ("waiting","in_progress") AND DATE(v.visit_date) < ?)
                           ORDER BY v.lane_number, v.queue_position ASC');
    $stmt->execute([$today, $today]);
    $visits = $stmt->fetchAll();
    foreach ($visits as &$v) {
        $v['visit_date_shamsi'] = jdate('H:i', strtotime($v['visit_date']));
        if ($v['estimated_completion_time']) {
            $v['estimated_completion_time_shamsi'] = jdate('H:i', strtotime($v['estimated_completion_time']));
        }
        // جزئیات سرویس‌ها (برای نمایان‌سازی خدمات بدون قیمت نهایی)
        $v['services_detail'] = getVisitServicesDetail((int)$v['visit_id']);
    }
    return $visits;
}

/**
 * ویرایش نوع سرویس و مبلغ (نسخه قدیمی)
 */
function updateVisitService(int $visit_id, string $service_type, int $total_cost): bool {
    global $pdo;
    $stmt = $pdo->prepare('UPDATE car_visits SET total_cost = :cost WHERE visit_id = :id');
    return $stmt->execute(['cost' => $total_cost, 'id' => $visit_id]);
}

/**
 * حذف یک مراجعه
 */
function deleteVisit(int $visit_id): bool {
    global $pdo;
    logAudit('delete', 'visit', $visit_id);
    $stmt = $pdo->prepare('DELETE FROM car_visits WHERE visit_id = ?');
    return $stmt->execute([$visit_id]);
}

/**
 * محاسبه جمع کل مبلغ سرویس‌ها (با احتساب تیپ و گروه) – نسخه قدیمی
 */
function calculateServiceCost(string $service_type, string $type_group = 'passenger_domestic', ?int $tier_id = null): int {
    $services = explode(':', $service_type);
    $total = 0;
    foreach ($services as $srv) {
        $srv = trim($srv);
        if ($srv === '') continue;
        $total += getServicePrice($srv, $type_group, $tier_id);
    }
    return $total;
}

/**
 * دریافت قیمت یک سرویس (بر اساس گروه خودرو و تیپ)
 * اول قیمت مستقیم گروه را جستجو می‌کند، در صورت نبود از قیمت مرجع × ضریب گروه استفاده می‌کند
 * ضریب تیپ فقط در حالت group_and_tier اعمال می‌شود
 */
function getServicePrice(string $service_name, string $type_group = 'passenger_domestic', ?int $tier_id = null): int {
    global $pdo;

    // ۱. جستجوی قیمت مستقیم برای گروه خودرو
    $stmt = $pdo->prepare('SELECT sp.price
                           FROM service_pricing sp
                           JOIN services s ON sp.service_id = s.service_id
                           WHERE s.service_name = ? AND sp.type_group = ?
                           AND (sp.valid_to IS NULL OR sp.valid_to >= CURDATE())
                           ORDER BY sp.valid_from DESC LIMIT 1');
    $stmt->execute([$service_name, $type_group]);
    $row = $stmt->fetch();
    if ($row) {
        $basePrice = (int)$row['price'];
    } else {
        // ۲. استفاده از قیمت مرجع (passenger_domestic) × ضریب گروه
        $stmt = $pdo->prepare('SELECT sp.price
                               FROM service_pricing sp
                               JOIN services s ON sp.service_id = s.service_id
                               WHERE s.service_name = ? AND sp.type_group = "passenger_domestic"
                               AND (sp.valid_to IS NULL OR sp.valid_to >= CURDATE())
                               ORDER BY sp.valid_from DESC LIMIT 1');
        $stmt->execute([$service_name]);
        $row = $stmt->fetch();
        $basePrice = $row ? (int)$row['price'] : 0;

        if ($basePrice > 0 && $type_group !== 'passenger_domestic') {
            $stmtG = $pdo->prepare('SELECT price_multiplier FROM vehicle_type_groups WHERE type_group = ?');
            $stmtG->execute([$type_group]);
            $groupRow = $stmtG->fetch();
            $groupMultiplier = $groupRow ? (float)$groupRow['price_multiplier'] : 1.0;
            $basePrice = (int)round($basePrice * $groupMultiplier);
        }
    }

    if ($basePrice === 0) return 0;

    // ۳. اعمال ضریب تیپ فقط وقتی pricing_mode روی group_and_tier باشد
    $multiplier = 1.0;
    $pricingMode = 'group_only';
    try {
        $modeStmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = "pricing_mode" LIMIT 1');
        $modeStmt->execute();
        $pricingMode = (string)($modeStmt->fetchColumn() ?: 'group_only');
    } catch (Throwable $e) {
        $pricingMode = 'group_only';
    }

    if ($pricingMode === 'group_and_tier' && $tier_id) {
        $tStmt = $pdo->prepare('SELECT multiplier FROM tiers WHERE tier_id = ? AND is_active = 1');
        $tStmt->execute([$tier_id]);
        $tier = $tStmt->fetch();
        if ($tier) {
            $multiplier = (float)$tier['multiplier'];
        }
    }
    return (int)round($basePrice * $multiplier);
}

// ================================================================
// توابع گزارش‌گیری
// ================================================================

function getSummaryReport(string $from, string $to) {
    global $pdo;
    $sql = 'SELECT COUNT(*) AS visit_count,
                   SUM(total_cost) AS total_cost,
                   COALESCE((SELECT SUM(vp.amount) FROM visit_payments vp JOIN car_visits v2 ON vp.visit_id = v2.visit_id WHERE DATE(v2.visit_date) BETWEEN :from2 AND :to2), 0) AS total_income
            FROM car_visits
            WHERE DATE(visit_date) BETWEEN :from AND :to';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':from' => $from, ':to' => $to, ':from2' => $from, ':to2' => $to]);
    $summary = $stmt->fetch() ?: [];
    $summary['visit_count'] = (int)($summary['visit_count'] ?? 0);
    $summary['total_cost'] = (int)($summary['total_cost'] ?? 0);
    $summary['total_income'] = (int)($summary['total_income'] ?? 0);
    return $summary;
}

function getOperationalSummary(string $from, string $to): array {
    $summary = getSummaryReport($from, $to);

    global $pdo;
    $stmt = $pdo->prepare('SELECT
            SUM(CASE WHEN payment_status = "unpaid" THEN 1 ELSE 0 END) AS unpaid_count,
            SUM(CASE WHEN payment_status = "partial" THEN 1 ELSE 0 END) AS partial_count,
            SUM(CASE WHEN status = "canceled" THEN 1 ELSE 0 END) AS canceled_count,
            AVG(CASE
                WHEN actual_completion_time IS NOT NULL
                THEN TIMESTAMPDIFF(MINUTE, visit_date, actual_completion_time)
                ELSE NULL
            END) AS avg_completion_minutes
        FROM car_visits
        WHERE DATE(visit_date) BETWEEN :from AND :to');
    $stmt->execute([':from' => $from, ':to' => $to]);
    $ops = $stmt->fetch() ?: [];

    $visitCount = max(0, (int)$summary['visit_count']);
    $totalCost = max(0, (int)$summary['total_cost']);
    $totalIncome = max(0, (int)$summary['total_income']);

    return $summary + [
        'avg_ticket' => $visitCount > 0 ? (int)round($totalCost / $visitCount) : 0,
        'collection_rate' => $totalCost > 0 ? round(($totalIncome / $totalCost) * 100, 1) : 0,
        'unpaid_count' => (int)($ops['unpaid_count'] ?? 0),
        'partial_count' => (int)($ops['partial_count'] ?? 0),
        'canceled_count' => (int)($ops['canceled_count'] ?? 0),
        'avg_completion_minutes' => $ops['avg_completion_minutes'] !== null ? (int)round((float)$ops['avg_completion_minutes']) : null,
    ];
}

function getVisitsInRange(string $from, string $to): array {
    global $pdo;
    $sql = 'SELECT v.*, c.plate_number, c.model, c.color, c.owner_name,
                   (SELECT GROUP_CONCAT(s.service_name SEPARATOR " + ") FROM visit_services vs JOIN services s ON vs.service_id = s.service_id WHERE vs.visit_id = v.visit_id) as services_list,
                   COALESCE((SELECT SUM(vp.amount) FROM visit_payments vp WHERE vp.visit_id = v.visit_id), 0) as paid_amount,
                   (SELECT payment_method FROM visit_payments vp WHERE vp.visit_id = v.visit_id ORDER BY vp.payment_id DESC LIMIT 1) as payment_method
            FROM car_visits v
            JOIN cars c ON v.car_id = c.car_id
            WHERE DATE(v.visit_date) BETWEEN :from AND :to
            ORDER BY v.visit_date DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':from' => $from, ':to' => $to]);
    $visits = $stmt->fetchAll();
    foreach ($visits as &$v) {
        $v['visit_date_shamsi'] = jdate('Y/m/d H:i', strtotime($v['visit_date']));
        if (!empty($v['estimated_completion_time'])) {
            $v['estimated_completion_time_shamsi'] = jdate('Y/m/d H:i', strtotime($v['estimated_completion_time']));
        }
        if (!empty($v['actual_completion_time'])) {
            $v['actual_completion_time_shamsi'] = jdate('Y/m/d H:i', strtotime($v['actual_completion_time']));
        }
    }
    return $visits;
}

function getIncomeByPeriod(string $period = 'daily', ?string $start = null, ?string $end = null): array {
    global $pdo;
    switch ($period) {
        case 'daily':
            $groupBy    = 'DATE(visit_date)';
            $labelFormat = 'DATE_FORMAT(visit_date, "%Y-%m-%d")';
            break;
        case 'weekly':
            $groupBy    = 'YEARWEEK(visit_date, 1)';
            $labelFormat = "CONCAT(YEAR(visit_date), ' W', WEEK(visit_date, 1))";
            break;
        case 'monthly':
            $groupBy    = 'DATE_FORMAT(visit_date, "%Y-%m")';
            $labelFormat = 'DATE_FORMAT(visit_date, "%Y-%m")';
            break;
        default:
            $groupBy    = 'DATE(visit_date)';
            $labelFormat = 'DATE(visit_date)';
    }

    $sql = "SELECT {$labelFormat} AS period_label,
                   MIN(visit_date) AS period_start,
                   COUNT(*) AS visit_count,
                   SUM(total_cost) AS total_cost,
                   COALESCE(SUM(vp.total_paid), 0) AS total_income
            FROM car_visits v
            LEFT JOIN (SELECT visit_id, SUM(amount) AS total_paid FROM visit_payments GROUP BY visit_id) vp ON vp.visit_id = v.visit_id
            WHERE 1=1";

    $params = [];
    if ($start) {
        $sql .= ' AND DATE(visit_date) >= :from';
        $params[':from'] = $start;
    }
    if ($end) {
        $sql .= ' AND DATE(visit_date) <= :to';
        $params[':to'] = $end;
    }
    $sql .= " GROUP BY {$groupBy} ORDER BY period_start ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $data = $stmt->fetchAll();

    foreach ($data as &$row) {
        if ($period === 'daily') {
            $row['period_label_shamsi'] = jdate('Y/m/d', strtotime($row['period_start']));
        } elseif ($period === 'monthly') {
            $row['period_label_shamsi'] = jdate('Y/m', strtotime($row['period_start']));
        } else {
            $row['period_label_shamsi'] = $row['period_label'];
        }
    }
    return $data;
}

function getPopularServices(?string $from = null, ?string $to = null): array {
    global $pdo;
    $sql = 'SELECT vs.visit_id, s.service_name, vs.final_price, v.payment_status
            FROM visit_services vs
            JOIN services s ON vs.service_id = s.service_id
            JOIN car_visits v ON vs.visit_id = v.visit_id
            WHERE 1=1';
    $params = [];
    if ($from) {
        $sql .= ' AND v.visit_date >= :from';
        $params[':from'] = $from . ' 00:00:00';
    }
    if ($to) {
        $sql .= ' AND v.visit_date <= :to';
        $params[':to'] = $to . ' 23:59:59';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $stats = [];
    foreach ($rows as $r) {
        $name = $r['service_name'];
        if (!isset($stats[$name])) {
            $stats[$name] = ['count' => 0, 'income' => 0];
        }
        $stats[$name]['count']++;
        if ($r['payment_status'] === 'paid') {
            $stats[$name]['income'] += $r['final_price'];
        }
    }
    uasort($stats, fn($a, $b) => $b['count'] - $a['count']);
    $result = [];
    foreach ($stats as $service_name => $data) {
        $result[] = [
            'service_name' => $service_name,
            'count'        => $data['count'],
            'total_income' => $data['income']
        ];
    }
    return $result;
}

function getPeakHours(?string $from = null, ?string $to = null): array {
    global $pdo;
    $params = [];

    $sql = "SELECT HOUR(visit_date) AS hour, COUNT(*) AS count FROM car_visits WHERE 1=1";
    if ($from) {
        $sql .= ' AND DATE(visit_date) >= :from';
        $params[':from'] = $from;
    }
    if ($to) {
        $sql .= ' AND DATE(visit_date) <= :to';
        $params[':to'] = $to;
    }
    $sql .= ' GROUP BY HOUR(visit_date) ORDER BY hour';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $hourly = $stmt->fetchAll();

    $sql2 = "SELECT DAYOFWEEK(visit_date) AS dow, COUNT(*) AS count FROM car_visits WHERE 1=1";
    if ($from) $sql2 .= ' AND visit_date >= :from';
    if ($to)   $sql2 .= ' AND visit_date <= :to';
    $sql2 .= ' GROUP BY DAYOFWEEK(visit_date) ORDER BY dow';
    $stmt2 = $pdo->prepare($sql2);
    $stmt2->execute($params);
    $weekday = $stmt2->fetchAll();

    $daysMap = [
        1 => 'یکشنبه',
        2 => 'دوشنبه',
        3 => 'سه‌شنبه',
        4 => 'چهارشنبه',
        5 => 'پنجشنبه',
        6 => 'جمعه',
        7 => 'شنبه'
    ];
    foreach ($weekday as &$d) {
        $d['day_name'] = $daysMap[$d['dow']] ?? $d['dow'];
    }

    return [
        'hourly'  => $hourly,
        'weekday' => $weekday
    ];
}
