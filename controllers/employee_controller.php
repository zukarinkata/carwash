<?php
require_once __DIR__ . '/../includes/db.php';

/**
 * اعتبارسنجی داده‌های کارمند.
 *
 * @return array لیست پیام‌های خطا (خالی = معتبر)
 */
function validateEmployeeData(array $data): array {
    $errors = [];

    if (mb_strlen(trim($data['first_name'] ?? '')) === 0) {
        $errors[] = 'نام الزامی است.';
    } elseif (mb_strlen(trim($data['first_name'])) > 100) {
        $errors[] = 'نام نمی‌تواند بیش از ۱۰۰ کاراکتر باشد.';
    }

    if (mb_strlen(trim($data['last_name'] ?? '')) === 0) {
        $errors[] = 'نام خانوادگی الزامی است.';
    } elseif (mb_strlen(trim($data['last_name'])) > 100) {
        $errors[] = 'نام خانوادگی نمی‌تواند بیش از ۱۰۰ کاراکتر باشد.';
    }

    $employmentDate = trim($data['employment_date'] ?? '');
    if ($employmentDate === '') {
        $errors[] = 'تاریخ استخدام الزامی است.';
    } else {
        $dt = DateTime::createFromFormat('Y-m-d', $employmentDate);
        if (!$dt || $dt->format('Y-m-d') !== $employmentDate) {
            $errors[] = 'تاریخ استخدام نامعتبر است.';
        }
    }

    $mobile = trim($data['mobile_phone'] ?? '');
    if ($mobile !== '' && !preg_match('/^09\d{9}$/', $mobile)) {
        $errors[] = 'شماره موبایل باید به فرمت 09xxxxxxxxx باشد.';
    }

    // اگر حقوق یا کمیسیون خالی بماند، صفر در نظر گرفته می‌شود تا ثبت اولیه کارمند ساده‌تر باشد
    $salaryRaw = $data['monthly_salary'] ?? '';
    if (is_string($salaryRaw)) $salaryRaw = trim($salaryRaw);
    if ($salaryRaw === '' || $salaryRaw === null) {
        $salaryRaw = 0;
    }
    if (!is_numeric($salaryRaw) || (float)$salaryRaw < 0) {
        $errors[] = 'حقوق ماهانه باید عددی و بزرگ‌تر یا مساوی صفر باشد.';
    }

    $commissionRaw = $data['commission_percentage'] ?? '';
    if (is_string($commissionRaw)) $commissionRaw = trim($commissionRaw);
    if ($commissionRaw === '' || $commissionRaw === null) {
        $commissionRaw = 0;
    }
    if (!is_numeric($commissionRaw) || (float)$commissionRaw < 0 || (float)$commissionRaw > 100) {
        $errors[] = 'درصد کمیسیون باید عددی بین ۰ تا ۱۰۰ باشد.';
    }

    return $errors;
}

function getEmployees(bool $activeOnly = true, ?string $search = null): array {
    global $pdo;
    $sql = 'SELECT * FROM employees WHERE 1=1';
    $params = [];
    if ($activeOnly) {
        $sql .= ' AND is_active = 1';
    }
    if ($search !== null && $search !== '') {
        $sql .= ' AND (first_name LIKE :q1 OR last_name LIKE :q2 OR mobile_phone LIKE :q3)';
        $params[':q1'] = '%' . $search . '%';
        $params[':q2'] = '%' . $search . '%';
        $params[':q3'] = '%' . $search . '%';
    }
    $sql .= ' ORDER BY last_name, first_name';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function getEmployee(int $id): ?array {
    global $pdo;
    $stmt = $pdo->prepare('SELECT * FROM employees WHERE employee_id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function createEmployee(array $data): int {
    global $pdo;
    $stmt = $pdo->prepare('INSERT INTO employees (first_name, last_name, employment_date, mobile_phone, monthly_salary, commission_percentage, notes, created_by)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        trim($data['first_name']),
        trim($data['last_name']),
        $data['employment_date'],
        trim($data['mobile_phone'] ?? '') ?: null,
        (float)$data['monthly_salary'],
        (float)$data['commission_percentage'],
        $data['notes'] ?? null,
        $_SESSION['user_id'] ?? null,
    ]);
    $id = (int)$pdo->lastInsertId();
    require_once __DIR__ . '/audit_controller.php';
    logAudit('create', 'employee', $id, null, $data);
    return $id;
}

function updateEmployee(int $id, array $data): bool {
    global $pdo;
    $old = getEmployee($id);
    if (!$old) return false;
    $stmt = $pdo->prepare('UPDATE employees SET first_name = ?, last_name = ?, employment_date = ?, mobile_phone = ?, monthly_salary = ?, commission_percentage = ?, notes = ? WHERE employee_id = ?');
    $ok = $stmt->execute([
        trim($data['first_name']),
        trim($data['last_name']),
        $data['employment_date'],
        trim($data['mobile_phone'] ?? '') ?: null,
        (float)$data['monthly_salary'],
        (float)$data['commission_percentage'],
        $data['notes'] ?? null,
        $id,
    ]);
    if ($ok) {
        require_once __DIR__ . '/audit_controller.php';
        logAudit('update', 'employee', $id, $old, $data);
    }
    return $ok;
}

/**
 * حذف نرم کارمند (غیرفعال‌سازی) تا سابقه حضور و غیاب و هزینه‌ها حفظ شود.
 */
function deleteEmployee(int $id): bool {
    global $pdo;
    $old = getEmployee($id);
    if (!$old) return false;
    $stmt = $pdo->prepare('UPDATE employees SET is_active = 0 WHERE employee_id = ?');
    $ok = $stmt->execute([$id]);
    if ($ok) {
        require_once __DIR__ . '/audit_controller.php';
        logAudit('delete', 'employee', $id, $old, null);
    }
    return $ok;
}

function countActiveEmployees(): int {
    global $pdo;
    $stmt = $pdo->query('SELECT COUNT(*) FROM employees WHERE is_active = 1');
    return (int)$stmt->fetchColumn();
}