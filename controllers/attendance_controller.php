<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/employee_controller.php';

const ATTENDANCE_STATUSES = ['present', 'absent', 'leave', 'late', 'half_day'];

const ATTENDANCE_STATUS_LABELS = [
    'present'  => 'حاضر',
    'absent'   => 'غایب',
    'leave'    => 'مرخصی',
    'late'     => 'تأخیر',
    'half_day' => 'نیم‌روز',
];

/**
 * اعتبارسنجی داده‌های حضور و غیاب.
 *
 * @return array لیست پیام‌های خطا (خالی = معتبر)
 */
function validateAttendanceData(array $data): array {
    $errors = [];

    $employeeId = (int)($data['employee_id'] ?? 0);
    if (!$employeeId) {
        $errors[] = 'انتخاب کارمند الزامی است.';
    } else {
        $employee = getEmployee($employeeId);
        if (!$employee || !$employee['is_active']) {
            $errors[] = 'کارمند انتخاب‌شده یافت نشد یا غیرفعال است.';
        }
    }

    $date = trim($data['attendance_date'] ?? '');
    if ($date === '') {
        $errors[] = 'تاریخ حضور الزامی است.';
    } else {
        $dt = DateTime::createFromFormat('Y-m-d', $date);
        if (!$dt || $dt->format('Y-m-d') !== $date) {
            $errors[] = 'تاریخ حضور نامعتبر است.';
        }
    }

    $checkIn = trim($data['check_in'] ?? '');
    $checkInValid = $checkIn === '';
    if ($checkIn !== '') {
        if (preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $checkIn)) {
            $checkInValid = true;
        } else {
            $errors[] = 'ساعت ورود نامعتبر است.';
        }
    }

    $checkOut = trim($data['check_out'] ?? '');
    $checkOutValid = $checkOut === '';
    if ($checkOut !== '') {
        if (preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $checkOut)) {
            $checkOutValid = true;
        } else {
            $errors[] = 'ساعت خروج نامعتبر است.';
        }
    }

    if ($checkInValid && $checkOutValid && $checkIn !== '' && $checkOut !== '' && strcmp(substr($checkOut, 0, 5), substr($checkIn, 0, 5)) <= 0) {
        $errors[] = 'ساعت خروج باید بعد از ساعت ورود باشد.';
    }

    if (!isset($data['status']) || !in_array($data['status'], ATTENDANCE_STATUSES, true)) {
        $errors[] = 'وضعیت حضور نامعتبر است.';
    }

    return $errors;
}

function getAttendanceRecords(?string $date = null, ?int $employeeId = null, ?string $from = null, ?string $to = null): array {
    global $pdo;
    $sql = 'SELECT a.*, e.first_name, e.last_name, e.mobile_phone
            FROM employee_attendance a
            INNER JOIN employees e ON a.employee_id = e.employee_id
            WHERE 1=1';
    $params = [];
    if ($date !== null && $date !== '') {
        $sql .= ' AND a.attendance_date = :date';
        $params[':date'] = $date;
    }
    if ($employeeId !== null && $employeeId > 0) {
        $sql .= ' AND a.employee_id = :employee_id';
        $params[':employee_id'] = $employeeId;
    }
    if ($from !== null && $from !== '') {
        $sql .= ' AND a.attendance_date >= :from';
        $params[':from'] = $from;
    }
    if ($to !== null && $to !== '') {
        $sql .= ' AND a.attendance_date <= :to';
        $params[':to'] = $to;
    }
    $sql .= ' ORDER BY a.attendance_date DESC, e.last_name, e.first_name';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function getAttendanceRecord(int $id): ?array {
    global $pdo;
    $stmt = $pdo->prepare('SELECT a.*, e.first_name, e.last_name
                           FROM employee_attendance a
                           INNER JOIN employees e ON a.employee_id = e.employee_id
                           WHERE a.attendance_id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function getAttendanceByEmployeeAndDate(int $employeeId, string $date): ?array {
    global $pdo;
    $stmt = $pdo->prepare('SELECT * FROM employee_attendance WHERE employee_id = ? AND attendance_date = ?');
    $stmt->execute([$employeeId, $date]);
    return $stmt->fetch() ?: null;
}

function createAttendance(array $data): int {
    global $pdo;
    $stmt = $pdo->prepare('INSERT INTO employee_attendance (employee_id, attendance_date, check_in, check_out, status, notes, created_by)
                           VALUES (?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        (int)$data['employee_id'],
        $data['attendance_date'],
        trim($data['check_in'] ?? '') ?: null,
        trim($data['check_out'] ?? '') ?: null,
        $data['status'],
        $data['notes'] ?? null,
        $_SESSION['user_id'] ?? null,
    ]);
    $id = (int)$pdo->lastInsertId();
    require_once __DIR__ . '/audit_controller.php';
    logAudit('create', 'employee_attendance', $id, null, $data);
    return $id;
}

function updateAttendance(int $id, array $data): bool {
    global $pdo;
    $old = getAttendanceRecord($id);
    if (!$old) return false;
    $stmt = $pdo->prepare('UPDATE employee_attendance SET check_in = ?, check_out = ?, status = ?, notes = ? WHERE attendance_id = ?');
    $ok = $stmt->execute([
        trim($data['check_in'] ?? '') ?: null,
        trim($data['check_out'] ?? '') ?: null,
        $data['status'],
        $data['notes'] ?? null,
        $id,
    ]);
    if ($ok) {
        require_once __DIR__ . '/audit_controller.php';
        logAudit('update', 'employee_attendance', $id, $old, $data);
    }
    return $ok;
}


/**
 * ثبت یا به‌روزرسانی خودکار رکورد روزانه برای یک کارمند (upsert بر اساس کلید یکتا).
 */
function upsertAttendance(int $employeeId, string $date, ?string $checkIn, ?string $checkOut, string $status, ?string $notes = null): int {
    global $pdo;
    $stmt = $pdo->prepare('INSERT INTO employee_attendance (employee_id, attendance_date, check_in, check_out, status, notes, created_by)
                           VALUES (?, ?, ?, ?, ?, ?, ?)
                           ON DUPLICATE KEY UPDATE check_in = VALUES(check_in), check_out = VALUES(check_out), status = VALUES(status), notes = VALUES(notes)');
    $stmt->execute([
        $employeeId,
        $date,
        $checkIn ?: null,
        $checkOut ?: null,
        $status,
        $notes,
        $_SESSION['user_id'] ?? null,
    ]);
    $record = getAttendanceByEmployeeAndDate($employeeId, $date);
    $id = (int)($record['attendance_id'] ?? 0);
    require_once __DIR__ . '/audit_controller.php';
    logAudit('upsert', 'employee_attendance', $id, null, [
        'employee_id' => $employeeId, 'attendance_date' => $date, 'status' => $status,
    ]);
    return $id;
}

/**
 * ثبت سریع ورود (check-in) برای روز جاری؛ در صورت وجود رکورد، ساعت ورود به‌روزرسانی می‌شود.
 */
function recordCheckIn(int $employeeId): int {
    return upsertAttendance(
        $employeeId,
        date('Y-m-d'),
        date('H:i:s'),
        null,
        date('H:i:s') > '09:00:00' ? 'late' : 'present',
        null
    );
}

/**
 * ثبت سریع خروج (check-out) برای روز جاری.
 */
function recordCheckOut(int $employeeId): bool {
    global $pdo;
    $record = getAttendanceByEmployeeAndDate($employeeId, date('Y-m-d'));
    if (!$record) return false;
    $stmt = $pdo->prepare('UPDATE employee_attendance SET check_out = ? WHERE attendance_id = ?');
    $ok = $stmt->execute([date('H:i:s'), (int)$record['attendance_id']]);
    if ($ok) {
        require_once __DIR__ . '/audit_controller.php';
        logAudit('checkout', 'employee_attendance', (int)$record['attendance_id'], $record, null);
    }
    return $ok;
}

function deleteAttendance(int $id): bool {
    global $pdo;
    $old = getAttendanceRecord($id);
    if (!$old) return false;
    $stmt = $pdo->prepare('DELETE FROM employee_attendance WHERE attendance_id = ?');
    $ok = $stmt->execute([$id]);
    if ($ok) {
        require_once __DIR__ . '/audit_controller.php';
        logAudit('delete', 'employee_attendance', $id, $old, null);
    }
    return $ok;
}

/**
 * محاسبه ساعات کارکرد بین ورود و خروج (به ساعت).
 */
function attendanceWorkedHours(?string $checkIn, ?string $checkOut): ?float {
    if (!$checkIn || !$checkOut) return null;
    $in = strtotime('1970-01-01 ' . $checkIn);
    $out = strtotime('1970-01-01 ' . $checkOut);
    if ($in === false || $out === false || $out <= $in) return null;
    return round(($out - $in) / 3600, 2);
}