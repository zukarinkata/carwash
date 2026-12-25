<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/jdf.php';
require_once __DIR__ . '/../controllers/audit_controller.php';
require_once __DIR__ . '/../controllers/bot_controller.php';

// ================================================================
// مدیریت شیفت‌ها
// ================================================================

function openShift(int $user_id, string $shift_type, int $opening_cash = 0): int {
    global $pdo;
    $stmt = $pdo->prepare('INSERT INTO shifts (user_id, shift_type, opening_cash, status) VALUES (?, ?, ?, "open")');
    $stmt->execute([$user_id, $shift_type, $opening_cash]);
    $shiftId = (int)$pdo->lastInsertId();
    logAudit('open_shift', 'shift', $shiftId, null, ['shift_type' => $shift_type, 'opening_cash' => $opening_cash]);
    return $shiftId;
}

function closeShift(int $shift_id, int|float $closing_cash, ?string $notes = null): bool {
    global $pdo;
    $stmt = $pdo->prepare('SELECT shift_id, opening_cash, start_time, end_time FROM shifts WHERE shift_id = ? AND status = "open"');
    $stmt->execute([$shift_id]);
    $shift = $stmt->fetch();
    if (!$shift) return false;

    $start = $shift['start_time'];
    $end = $shift['end_time'] ?: date('Y-m-d H:i:s');

    $stmtIncome = $pdo->prepare('SELECT COALESCE(SUM(vp.amount),0) AS cash_sum
                                 FROM visit_payments vp
                                 JOIN car_visits v ON vp.visit_id = v.visit_id
                                 WHERE vp.payment_method = "cash"
                                   AND v.visit_date BETWEEN ? AND ?');
    $stmtIncome->execute([$start, $end]);
    $expected = (int)$shift['opening_cash'] + (int)$stmtIncome->fetch()['cash_sum'];
    $difference = (int)$closing_cash - $expected;

    $stmt = $pdo->prepare('UPDATE shifts SET end_time = NOW(), closing_cash = ?, expected_cash = ?, difference = ?, status = "closed", notes = ? WHERE shift_id = ?');
    $stmt->execute([(int)$closing_cash, $expected, $difference, $notes, $shift_id]);
    logAudit('close_shift', 'shift', $shift_id, null, ['closing_cash' => (int)$closing_cash, 'difference' => $difference]);

    // اطلاع‌رسانی تلگرام به مدیران: شیفت بسته شد
    tgNotifyAdminsShiftClosed($shift_id, (int)$closing_cash, $expected, $difference);

    return true;
}

function hasCarsInQueue(): bool {
    return count(getActiveQueueCars()) > 0;
}

/**
 * خودروهای واقعاً در صف (waiting / in_progress) — بدون محدودیت تاریخ.
 * شامل خدمات چندروزه (مانند صافکاری و نقاشی) که از شیفت‌های قبلی باقی مانده‌اند.
 * خودروهای تحویل‌شده، آماده‌تحویلِ بسته‌شده یا لغوشده شمرده نمی‌شوند.
 *
 * @return array هر ردیف: visit_id, plate_number, owner_name, visit_date,
 *               days_in_queue, services_list
 */
function getActiveQueueCars(): array {
    global $pdo;
    require_once __DIR__ . '/../includes/jdf.php';
    $sql = 'SELECT v.visit_id, v.visit_date, v.estimated_completion_time, v.status,
                   c.plate_number, c.owner_name,
                   (SELECT GROUP_CONCAT(s.service_name SEPARATOR " + ")
                      FROM visit_services vs JOIN services s ON vs.service_id = s.service_id
                     WHERE vs.visit_id = v.visit_id) AS services_list
            FROM car_visits v
            JOIN cars c ON v.car_id = c.car_id
            WHERE v.status IN ("waiting", "in_progress")
            ORDER BY v.visit_date ASC, v.lane_number ASC, v.queue_position ASC';
    $rows = $pdo->query($sql)->fetchAll();

    $todayTs = strtotime(date('Y-m-d'));
    foreach ($rows as &$r) {
        $days = (int)floor(($todayTs - strtotime(date('Y-m-d', strtotime($r['visit_date'])))) / 86400);
        $r['days_in_queue'] = max(0, $days);
        $r['visit_date_shamsi'] = jdate('Y/m/d', strtotime($r['visit_date']));
    }
    unset($r);
    return $rows;
}

/**
 * بستن شیفت‌های تکراری/فراموش‌شده.
 * جدیدترین شیفت باز می‌ماند، بقیه بسته می‌شوند.
 *
 * @return array ['closed' => int, 'errors' => int, 'message' => string]
 */
function closeOldShifts(): array {
    global $pdo;
    $stmt = $pdo->prepare('SELECT shift_id, opening_cash, start_time
                           FROM shifts
                           WHERE status = "open"
                           ORDER BY start_time DESC');
    $stmt->execute();
    $openShifts = $stmt->fetchAll();

    if (count($openShifts) <= 1) {
        return ['closed' => 0, 'errors' => 0, 'message' => 'شیفت تکراری‌ای برای بستن وجود ندارد.'];
    }

    $closed = 0;
    $errors = 0;
    foreach (array_slice($openShifts, 1) as $shift) {
        $shiftDate = date('Y-m-d', strtotime($shift['start_time']));
        $income = getDailyIncome($shiftDate);
        $expected = (int)$shift['opening_cash'] + (int)($income['cash_income'] ?? 0);
        $ok = closeShift((int)$shift['shift_id'], $expected, 'بسته‌شدنی خودکار - شیفت تکراری/فراموش‌شده');
        if ($ok) {
            $closed++;
        } else {
            $errors++;
        }
    }

    $message = $errors > 0
        ? "{$closed} شیفت بسته شد اما {$errors} مورد با خطا مواجه شد."
        : "{$closed} شیفت قدیمی با موفقیت بسته شد. جدیدترین شیفت باز ماند.";
    return ['closed' => $closed, 'errors' => $errors, 'message' => $message];
}

function getOpenShift(?int $user_id = null): ?array {
    global $pdo;
    $sql = 'SELECT s.*, u.username FROM shifts s JOIN users u ON s.user_id = u.user_id WHERE s.status = "open"';
    $params = [];
    if ($user_id) {
        $sql .= ' AND s.user_id = ?';
        $params[] = $user_id;
    }
    $sql .= ' ORDER BY s.start_time DESC LIMIT 1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetch() ?: null;
}

function getShifts(string $from, string $to): array {
    global $pdo;
    $stmt = $pdo->prepare('SELECT s.*, u.username,
                           TIMESTAMPDIFF(MINUTE, s.start_time, COALESCE(s.end_time, NOW())) AS duration_minutes
                           FROM shifts s JOIN users u ON s.user_id = u.user_id
                           WHERE DATE(s.start_time) BETWEEN ? AND ? ORDER BY s.start_time DESC');
    $stmt->execute([$from, $to]);
    return $stmt->fetchAll();
}

function getRecentShifts(int $limit = 10): array {
    global $pdo;
    $stmt = $pdo->prepare('SELECT s.*, u.username,
                           TIMESTAMPDIFF(MINUTE, s.start_time, COALESCE(s.end_time, NOW())) AS duration_minutes
                           FROM shifts s JOIN users u ON s.user_id = u.user_id
                           ORDER BY s.start_time DESC LIMIT ?');
    $stmt->execute([$limit]);
    return $stmt->fetchAll();
}

// ================================================================
// تسویه صندوق روزانه
// ================================================================

function getDailyIncome(string $date): array {
    global $pdo;
    $stmt = $pdo->prepare('SELECT
        COALESCE(SUM(vp.amount), 0) AS total_income,
        COALESCE(SUM(CASE WHEN vp.payment_method = "cash" THEN vp.amount ELSE 0 END), 0) AS cash_income,
        COALESCE(SUM(CASE WHEN vp.payment_method = "POS" THEN vp.amount ELSE 0 END), 0) AS pos_income,
        COALESCE(SUM(CASE WHEN vp.payment_method = "wallet" THEN vp.amount ELSE 0 END), 0) AS wallet_income,
        COALESCE(SUM(CASE WHEN vp.payment_method = "C2C" THEN vp.amount ELSE 0 END), 0) AS c2c_income
    FROM visit_payments vp
    JOIN car_visits v ON vp.visit_id = v.visit_id
    WHERE DATE(v.visit_date) = ?');
    $stmt->execute([$date]);
    $income = $stmt->fetch();

    $stmtVisits = $pdo->prepare('SELECT
        COUNT(*) AS total_visits,
        COALESCE(SUM(CASE WHEN payment_status = "paid" THEN 1 ELSE 0 END), 0) AS paid_visits,
        COALESCE(SUM(CASE WHEN payment_status != "paid" THEN 1 ELSE 0 END), 0) AS unpaid_visits
    FROM car_visits WHERE DATE(visit_date) = ?');
    $stmtVisits->execute([$date]);
    $visits = $stmtVisits->fetch();

    return array_merge($income, $visits);
}

function createSettlement(string $date, ?int $shift_id, int $actual_cash_counted, ?int $settled_by, ?string $notes = null): int {
    global $pdo;
    $income = getDailyIncome($date);
    $cash_difference = $actual_cash_counted - $income['cash_income'];

    $stmt = $pdo->prepare('INSERT INTO daily_settlements
        (settlement_date, shift_id, total_income, cash_income, pos_income, wallet_income, c2c_income,
         total_visits, paid_visits, unpaid_visits, actual_cash_counted, cash_difference, settled_by, settled_at, notes)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)
        ON DUPLICATE KEY UPDATE
            total_income = VALUES(total_income), cash_income = VALUES(cash_income),
            pos_income = VALUES(pos_income), wallet_income = VALUES(wallet_income),
            c2c_income = VALUES(c2c_income), total_visits = VALUES(total_visits),
            paid_visits = VALUES(paid_visits), unpaid_visits = VALUES(unpaid_visits),
            actual_cash_counted = VALUES(actual_cash_counted), cash_difference = VALUES(cash_difference),
            settled_by = VALUES(settled_by), settled_at = NOW(), notes = VALUES(notes)');
    $stmt->execute([
        $date, $shift_id, $income['total_income'], $income['cash_income'],
        $income['pos_income'], $income['wallet_income'], $income['c2c_income'],
        $income['total_visits'], $income['paid_visits'], $income['unpaid_visits'],
        $actual_cash_counted, $cash_difference, $settled_by, $notes
    ]);
    return (int)$pdo->lastInsertId();
}

function getSettlement(string $date): ?array {
    global $pdo;
    $stmt = $pdo->prepare('SELECT ds.*, u.username AS settler_name
                           FROM daily_settlements ds
                           LEFT JOIN users u ON ds.settled_by = u.user_id
                           WHERE ds.settlement_date = ?');
    $stmt->execute([$date]);
    return $stmt->fetch() ?: null;
}

function getSettlements(string $from, string $to): array {
    global $pdo;
    $stmt = $pdo->prepare('SELECT ds.*, u.username AS settler_name
                           FROM daily_settlements ds
                           LEFT JOIN users u ON ds.settled_by = u.user_id
                           WHERE ds.settlement_date BETWEEN ? AND ?
                           ORDER BY ds.settlement_date DESC');
    $stmt->execute([$from, $to]);
    return $stmt->fetchAll();
}

function getRecentSettlements(int $limit = 7): array {
    global $pdo;
    $stmt = $pdo->prepare('SELECT ds.*, u.username AS settler_name
                           FROM daily_settlements ds
                           LEFT JOIN users u ON ds.settled_by = u.user_id
                           ORDER BY ds.settlement_date DESC LIMIT ?');
    $stmt->execute([$limit]);
    return $stmt->fetchAll();
}

function getPaymentsByMethod(string $date): array {
    global $pdo;
    $stmt = $pdo->prepare('SELECT vp.payment_method, vp.amount, vp.reference_number, vp.payment_date,
                           c.plate_number, c.model, c.owner_name, v.visit_id
                           FROM visit_payments vp
                           JOIN car_visits v ON vp.visit_id = v.visit_id
                           JOIN cars c ON v.car_id = c.car_id
                           WHERE DATE(v.visit_date) = ?
                           ORDER BY vp.payment_date ASC');
    $stmt->execute([$date]);
    return $stmt->fetchAll();
}

// ================================================================
// مدیریت کیف پول مشتریان
// ================================================================

function topUpWallet(int $car_id, int $amount, ?string $notes = null, ?int $operator_id = null, ?int $shift_id = null): bool {
    global $pdo;
    if ($amount == 0) return false;
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT wallet_balance FROM cars WHERE car_id = ? FOR UPDATE');
        $stmt->execute([$car_id]);
        $car = $stmt->fetch();
        if (!$car) { $pdo->rollBack(); return false; }
        $newBalance = (int)$car['wallet_balance'] + $amount;

        $stmt = $pdo->prepare('UPDATE cars SET wallet_balance = ? WHERE car_id = ?');
        $stmt->execute([$newBalance, $car_id]);

        $stmt = $pdo->prepare('INSERT INTO wallet_transactions
            (car_id, amount, type, reason, shift_id, operator_id, balance_after, notes)
            VALUES (?, ?, "credit", "topup", ?, ?, ?, ?)');
        $stmt->execute([$car_id, $amount, $shift_id, $operator_id, $newBalance, $notes]);

        $pdo->commit();
        return true;
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("Wallet topup error: " . $e->getMessage());
        return false;
    }
}

function deductWallet(int $car_id, int $amount, ?string $reason = 'adjustment', ?int $visit_id = null, ?int $operator_id = null, ?string $notes = null): bool {
    global $pdo;
    if ($amount <= 0) return false;
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT wallet_balance FROM cars WHERE car_id = ? FOR UPDATE');
        $stmt->execute([$car_id]);
        $car = $stmt->fetch();
        if (!$car) { $pdo->rollBack(); return false; }
        $balance = (int)$car['wallet_balance'];
        if ($balance < $amount) { $pdo->rollBack(); return false; }

        $newBalance = $balance - $amount;
        $stmt = $pdo->prepare('UPDATE cars SET wallet_balance = ? WHERE car_id = ?');
        $stmt->execute([$newBalance, $car_id]);

        $stmt = $pdo->prepare('INSERT INTO wallet_transactions
            (car_id, amount, type, reason, visit_id, operator_id, balance_after, notes)
            VALUES (?, ?, "debit", ?, ?, ?, ?, ?)');
        $stmt->execute([$car_id, $amount, $reason, $visit_id, $operator_id, $newBalance, $notes]);

        $pdo->commit();
        return true;
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("Wallet deduct error: " . $e->getMessage());
        return false;
    }
}

function getWalletHistory(int $car_id): array {
    global $pdo;
    $stmt = $pdo->prepare('SELECT wt.*, v.visit_id AS linked_visit
                           FROM wallet_transactions wt
                           LEFT JOIN car_visits v ON wt.visit_id = v.visit_id
                           WHERE wt.car_id = ?
                           ORDER BY wt.created_at DESC');
    $stmt->execute([$car_id]);
    return $stmt->fetchAll();
}

function getWalletBalance(int $car_id): int {
    global $pdo;
    $stmt = $pdo->prepare('SELECT wallet_balance FROM cars WHERE car_id = ?');
    $stmt->execute([$car_id]);
    return (int)($stmt->fetchColumn() ?: 0);
}

// ================================================================
// تنظیمات سیستم
// ================================================================

function getSetting(string $key, ?string $default = null): ?string {
    global $pdo;
    $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
    $stmt->execute([$key]);
    $val = $stmt->fetchColumn();
    return $val !== false ? $val : $default;
}

function getAllSettings(): array {
    global $pdo;
    $stmt = $pdo->query('SELECT * FROM settings ORDER BY setting_group, setting_key');
    $rows = $stmt->fetchAll();
    $grouped = [];
    foreach ($rows as $r) {
        $grouped[$r['setting_group']][$r['setting_key']] = $r;
    }
    return $grouped;
}

function saveSettings(array $settings): bool {
    global $pdo;
    $stmt = $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
                           ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    foreach ($settings as $key => $value) {
        $stmt->execute([$key, $value]);
    }
    return true;
}

function getPricingMode(): string {
    return getSetting('pricing_mode', 'group_only');
}

function isTierPricingEnabled(): bool {
    return getPricingMode() === 'group_and_tier';
}

// ================================================================
// خروجی اکسل / گزارش قابل چاپ
// ================================================================

function getVisitsForExport(string $from, string $to): array {
    global $pdo;
    require_once __DIR__ . '/../includes/jdf.php';
    require_once __DIR__ . '/../includes/plate_helper.php';

    $sql = 'SELECT v.visit_date, c.plate_number, c.model, c.owner_name, c.phone_number,
                   GROUP_CONCAT(s.service_name SEPARATOR " + ") AS services,
                   v.total_cost,
                   COALESCE((SELECT SUM(vp.amount) FROM visit_payments vp WHERE vp.visit_id = v.visit_id), 0) AS paid_amount,
                   v.payment_status, v.status
            FROM car_visits v
            JOIN cars c ON v.car_id = c.car_id
            LEFT JOIN visit_services vs ON v.visit_id = vs.visit_id
            LEFT JOIN services s ON vs.service_id = s.service_id
            WHERE DATE(v.visit_date) BETWEEN ? AND ?
            GROUP BY v.visit_id
            ORDER BY v.visit_date DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$from, $to]);
    $rows = $stmt->fetchAll();

    $statusMap = ['waiting' => 'در انتظار', 'in_progress' => 'در حال انجام', 'ready' => 'آماده', 'delivered' => 'تحویل شده', 'canceled' => 'لغو شده'];
    $payMap = ['unpaid' => 'پرداخت نشده', 'paid' => 'پرداخت شده', 'partial' => 'جزئی'];

    $result = [['تاریخ', 'پلاک', 'مدل', 'مالک', 'تلفن', 'سرویس', 'مبلغ', 'پرداختی', 'وضعیت پرداخت', 'وضعیت']];
    foreach ($rows as $r) {
        $result[] = [
            jdate('Y/m/d H:i', strtotime($r['visit_date'])),
            $r['plate_number'] ?? '',
            $r['model'] ?? '',
            $r['owner_name'] ?? '',
            $r['phone_number'] ?? '',
            $r['services'] ?? '',
            (int)$r['total_cost'],
            (int)$r['paid_amount'],
            $payMap[$r['payment_status']] ?? $r['payment_status'],
            $statusMap[$r['status']] ?? $r['status'],
        ];
    }
    return $result;
}

function getPaymentsForExport(string $from, string $to): array {
    global $pdo;
    require_once __DIR__ . '/../includes/jdf.php';

    $sql = 'SELECT vp.payment_date, vp.payment_method, vp.amount, vp.reference_number,
                   c.plate_number, c.owner_name, v.visit_id
            FROM visit_payments vp
            JOIN car_visits v ON vp.visit_id = v.visit_id
            JOIN cars c ON v.car_id = c.car_id
            WHERE DATE(v.visit_date) BETWEEN ? AND ?
            ORDER BY vp.payment_date DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$from, $to]);
    $rows = $stmt->fetchAll();

    $methodLabels = ['cash' => 'نقد', 'POS' => 'کارتخوان', 'wallet' => 'کیف پول', 'C2C' => 'کارت به کارت'];

    $result = [['تاریخ پرداخت', 'روش پرداخت', 'مبلغ', 'شماره پیگیری', 'پلاک', 'مالک', 'شماره مراجعه']];
    foreach ($rows as $r) {
        $result[] = [
            jdate('Y/m/d H:i', strtotime($r['payment_date'])),
            $methodLabels[$r['payment_method']] ?? $r['payment_method'],
            (int)$r['amount'],
            $r['reference_number'] ?? '',
            $r['plate_number'] ?? '',
            $r['owner_name'] ?? '',
            (int)$r['visit_id'],
        ];
    }
    return $result;
}

function getCarsForExport(): array {
    global $pdo;
    require_once __DIR__ . '/../includes/jdf.php';

    $sql = 'SELECT c.plate_number, c.model, c.color, c.owner_name, c.phone_number,
                   vtg.title AS group_title, c.wallet_balance, c.registration_date
            FROM cars c
            LEFT JOIN vehicle_type_groups vtg ON c.type_group = vtg.type_group
            ORDER BY c.car_id';
    $stmt = $pdo->query($sql);
    $rows = $stmt->fetchAll();

    $result = [['پلاک', 'مدل', 'رنگ', 'مالک', 'تلفن', 'گروه خودرو', 'موجودی کیف پول', 'تاریخ ثبت']];
    foreach ($rows as $r) {
        $result[] = [
            $r['plate_number'] ?? '',
            $r['model'] ?? '',
            $r['color'] ?? '',
            $r['owner_name'] ?? '',
            $r['phone_number'] ?? '',
            $r['group_title'] ?? '',
            (int)$r['wallet_balance'],
            jdate('Y/m/d', strtotime($r['registration_date'])),
        ];
    }
    return $result;
}

// ================================================================
// گزارش بدهکاران (تحویل‌شده ولی پرداخت‌نشده/جزئی)
// ================================================================

function getDebtors(?string $from = null, ?string $to = null): array {
    global $pdo;
    $sql = 'SELECT v.visit_id, v.visit_date, v.total_cost, v.payment_status,
                   COALESCE((SELECT SUM(vp.amount) FROM visit_payments vp WHERE vp.visit_id = v.visit_id), 0) AS paid_amount,
                   c.car_id, c.plate_number, c.model, c.color, c.owner_name, c.phone_number
            FROM car_visits v
            JOIN cars c ON v.car_id = c.car_id
            WHERE v.payment_status IN ("unpaid", "partial")
              AND v.status IN ("delivered", "ready")';
    $params = [];
    if ($from) { $sql .= ' AND DATE(v.visit_date) >= ?'; $params[] = $from; }
    if ($to)   { $sql .= ' AND DATE(v.visit_date) <= ?'; $params[] = $to; }
    $sql .= ' ORDER BY v.visit_date DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$r) {
        $r['remaining'] = (int)$r['total_cost'] - (int)$r['paid_amount'];
    }
    return $rows;
}

function getDebtorsSummary(?string $from = null, ?string $to = null): array {
    global $pdo;
    $sql = 'SELECT COUNT(*) AS debtor_count,
                   SUM(v.total_cost) AS total_debt,
                   SUM(v.total_cost - COALESCE((SELECT SUM(vp.amount) FROM visit_payments vp WHERE vp.visit_id = v.visit_id), 0)) AS total_remaining
            FROM car_visits v
            WHERE v.payment_status IN ("unpaid", "partial")
              AND v.status IN ("delivered", "ready")';
    $params = [];
    if ($from) { $sql .= ' AND DATE(v.visit_date) >= ?'; $params[] = $from; }
    if ($to)   { $sql .= ' AND DATE(v.visit_date) <= ?'; $params[] = $to; }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return [
        'debtor_count' => (int)($row['debtor_count'] ?? 0),
        'total_debt'   => (int)($row['total_debt'] ?? 0),
        'total_remaining' => (int)($row['total_remaining'] ?? 0),
    ];
}

// ================================================================
// گزارش مراجعات لغوشده
// ================================================================

function getCanceledVisits(?string $from = null, ?string $to = null): array {
    global $pdo;
    $sql = 'SELECT v.visit_id, v.visit_date, v.total_cost, v.notes, v.payment_status,
                   COALESCE((SELECT SUM(vp.amount) FROM visit_payments vp WHERE vp.visit_id = v.visit_id), 0) AS paid_amount,
                   c.plate_number, c.model, c.owner_name, c.phone_number
            FROM car_visits v
            JOIN cars c ON v.car_id = c.car_id
            WHERE v.status = "canceled"';
    $params = [];
    if ($from) { $sql .= ' AND DATE(v.visit_date) >= ?'; $params[] = $from; }
    if ($to)   { $sql .= ' AND DATE(v.visit_date) <= ?'; $params[] = $to; }
    $sql .= ' ORDER BY v.visit_date DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function getCanceledSummary(?string $from = null, ?string $to = null): array {
    global $pdo;
    $sql = 'SELECT COUNT(*) AS canceled_count,
                   COALESCE(SUM(v.total_cost),0) AS lost_value
            FROM car_visits v
            WHERE v.status = "canceled"';
    $params = [];
    if ($from) { $sql .= ' AND DATE(v.visit_date) >= ?'; $params[] = $from; }
    if ($to)   { $sql .= ' AND DATE(v.visit_date) <= ?'; $params[] = $to; }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return [
        'canceled_count' => (int)($row['canceled_count'] ?? 0),
        'lost_value'     => (int)($row['lost_value'] ?? 0),
    ];
}

// ================================================================
// خروجی اکسل تسویه‌ها و شیفت‌ها
// ================================================================

function getSettlementsForExport(string $from, string $to): array {
    global $pdo;
    require_once __DIR__ . '/../includes/jdf.php';

    $sql = 'SELECT ds.settlement_date, ds.total_income, ds.cash_income, ds.pos_income,
                   ds.wallet_income, ds.c2c_income, ds.total_visits, ds.paid_visits,
                   ds.unpaid_visits, ds.actual_cash_counted, ds.cash_difference,
                   u.username AS settler
            FROM daily_settlements ds
            LEFT JOIN users u ON ds.settled_by = u.user_id
            WHERE ds.settlement_date BETWEEN ? AND ?
            ORDER BY ds.settlement_date DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$from, $to]);
    $rows = $stmt->fetchAll();

    $result = [['تاریخ', 'کل درآمد', 'نقدی', 'کارتخوان', 'کیف پول', 'کارت به کارت',
                'کل مراجعات', 'پرداخت‌شده', 'پرداخت‌نشده', 'نقد شمارش‌شده', 'اختلاف', 'تسویه‌کننده']];
    foreach ($rows as $r) {
        $result[] = [
            jdate('Y/m/d', strtotime($r['settlement_date'])),
            (int)$r['total_income'], (int)$r['cash_income'], (int)$r['pos_income'],
            (int)$r['wallet_income'], (int)$r['c2c_income'],
            (int)$r['total_visits'], (int)$r['paid_visits'], (int)$r['unpaid_visits'],
            (int)$r['actual_cash_counted'], (int)$r['cash_difference'],
            $r['settler'] ?? '—',
        ];
    }
    return $result;
}

function getShiftsForExport(string $from, string $to): array {
    global $pdo;
    require_once __DIR__ . '/../includes/jdf.php';

    $sql = 'SELECT s.start_time, s.end_time, s.shift_type, s.opening_cash, s.closing_cash,
                   s.expected_cash, s.difference, s.status, s.notes, u.username AS operator
            FROM shifts s
            JOIN users u ON s.user_id = u.user_id
            WHERE DATE(s.start_time) BETWEEN ? AND ?
            ORDER BY s.start_time DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$from, $to]);
    $rows = $stmt->fetchAll();

    $typeMap = ['morning' => 'صبح', 'evening' => 'عصر', 'full' => 'تمام‌وقت'];
    $statusMap = ['open' => 'باز', 'closed' => 'بسته'];

    $result = [['شروع', 'پایان', 'نوع', 'اپراتور', 'موجودی اولیه', 'نقد نهایی',
                'نقد انتظاری', 'اختلاف', 'وضعیت', 'یادداشت']];
    foreach ($rows as $r) {
        $result[] = [
            jdate('Y/m/d H:i', strtotime($r['start_time'])),
            $r['end_time'] ? jdate('Y/m/d H:i', strtotime($r['end_time'])) : '—',
            $typeMap[$r['shift_type']] ?? $r['shift_type'],
            $r['operator'] ?? '',
            (int)$r['opening_cash'], (int)$r['closing_cash'],
            (int)$r['expected_cash'], (int)$r['difference'],
            $statusMap[$r['status']] ?? $r['status'],
            $r['notes'] ?? '',
        ];
    }
    return $result;
}

// ================================================================
// خروجی اکسل تراکنش‌های کیف پول
// ================================================================

function getWalletTransactionsForExport(?string $from = null, ?string $to = null): array {
    global $pdo;
    require_once __DIR__ . '/../includes/jdf.php';

    $sql = 'SELECT wt.created_at, wt.amount, wt.type, wt.reason, wt.balance_after, wt.notes,
                   c.plate_number, c.owner_name
            FROM wallet_transactions wt
            JOIN cars c ON wt.car_id = c.car_id';
    $params = [];
    $where = [];
    if ($from) { $where[] = 'DATE(wt.created_at) >= ?'; $params[] = $from; }
    if ($to)   { $where[] = 'DATE(wt.created_at) <= ?'; $params[] = $to; }
    if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
    $sql .= ' ORDER BY wt.created_at DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $typeMap = ['credit' => 'واریز', 'debit' => 'برداشت'];
    $reasonMap = ['topup' => 'شارژ', 'payment' => 'پرداخت', 'refund' => 'بازگشت', 'adjustment' => 'تعدیل'];

    $result = [['تاریخ', 'پلاک', 'مالک', 'نوع', 'دلیل', 'مبلغ', 'موجودی پس از', 'یادداشت']];
    foreach ($rows as $r) {
        $result[] = [
            jdate('Y/m/d H:i', strtotime($r['created_at'])),
            $r['plate_number'] ?? '',
            $r['owner_name'] ?? '',
            $typeMap[$r['type']] ?? $r['type'],
            $reasonMap[$r['reason']] ?? $r['reason'],
            (int)$r['amount'],
            (int)$r['balance_after'],
            $r['notes'] ?? '',
        ];
    }
    return $result;
}
