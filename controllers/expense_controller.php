<?php
require_once __DIR__ . '/../includes/db.php';

const EXPENSE_CATEGORIES = ['salaries_wages', 'consumable_materials', 'rent', 'bills_utilities', 'repairs_maintenance', 'miscellaneous'];

const EXPENSE_CATEGORY_LABELS = [
    'salaries_wages'        => 'حقوق و دستمزد (Salaries and Wages)',
    'consumable_materials'  => 'مواد مصرفی (Consumable Materials)',
    'rent'                  => 'اجاره (Rent)',
    'bills_utilities'       => 'قبوض و خدمات (Bills and Utilities)',
    'repairs_maintenance'   => 'تعمیرات و نگهداری (Repairs and Maintenance)',
    'miscellaneous'         => 'متفرقه (Miscellaneous)',
];

/**
 * اعتبارسنجی داده‌های هزینه.
 *
 * @return array لیست پیام‌های خطا (خالی = معتبر)
 */
function validateExpenseData(array $data): array {
    $errors = [];

    $title = trim($data['title'] ?? '');
    if (mb_strlen($title) === 0) {
        $errors[] = 'عنوان هزینه الزامی است.';
    } elseif (mb_strlen($title) > 150) {
        $errors[] = 'عنوان هزینه نمی‌تواند بیش از ۱۵۰ کاراکتر باشد.';
    }

    if (!isset($data['amount']) || $data['amount'] === '' || !is_numeric($data['amount']) || (float)$data['amount'] <= 0) {
        $errors[] = 'مبلغ هزینه باید عددی و بزرگ‌تر از صفر باشد.';
    }

    if (!isset($data['category']) || !in_array($data['category'], EXPENSE_CATEGORIES, true)) {
        $errors[] = 'دسته‌بندی هزینه نامعتبر است.';
    }

    $date = trim($data['expense_date'] ?? '');
    if ($date === '') {
        $errors[] = 'تاریخ هزینه الزامی است.';
    } else {
        $dt = DateTime::createFromFormat('Y-m-d', $date);
        if (!$dt || $dt->format('Y-m-d') !== $date) {
            $errors[] = 'تاریخ هزینه نامعتبر است.';
        }
    }

    return $errors;
}

function getExpenses(?string $category = null, ?string $from = null, ?string $to = null): array {
    global $pdo;
    $sql = 'SELECT * FROM expenses WHERE 1=1';
    $params = [];
    if ($category !== null && $category !== '') {
        $sql .= ' AND category = :category';
        $params[':category'] = $category;
    }
    if ($from !== null && $from !== '') {
        $sql .= ' AND expense_date >= :from';
        $params[':from'] = $from;
    }
    if ($to !== null && $to !== '') {
        $sql .= ' AND expense_date <= :to';
        $params[':to'] = $to;
    }
    $sql .= ' ORDER BY expense_date DESC, expense_id DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function getExpense(int $id): ?array {
    global $pdo;
    $stmt = $pdo->prepare('SELECT * FROM expenses WHERE expense_id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function createExpense(array $data): int {
    global $pdo;
    $stmt = $pdo->prepare('INSERT INTO expenses (title, amount, category, expense_date, notes, created_by)
                           VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        trim($data['title']),
        (float)$data['amount'],
        $data['category'],
        $data['expense_date'],
        $data['notes'] ?? null,
        $_SESSION['user_id'] ?? null,
    ]);
    $id = (int)$pdo->lastInsertId();
    require_once __DIR__ . '/audit_controller.php';
    logAudit('create', 'expense', $id, null, $data);
    return $id;
}

function updateExpense(int $id, array $data): bool {
    global $pdo;
    $old = getExpense($id);
    if (!$old) return false;
    $stmt = $pdo->prepare('UPDATE expenses SET title = ?, amount = ?, category = ?, expense_date = ?, notes = ? WHERE expense_id = ?');
    $ok = $stmt->execute([
        trim($data['title']),
        (float)$data['amount'],
        $data['category'],
        $data['expense_date'],
        $data['notes'] ?? null,
        $id,
    ]);
    if ($ok) {
        require_once __DIR__ . '/audit_controller.php';
        logAudit('update', 'expense', $id, $old, $data);
    }
    return $ok;
}

function deleteExpense(int $id): bool {
    global $pdo;
    $old = getExpense($id);
    if (!$old) return false;
    $stmt = $pdo->prepare('DELETE FROM expenses WHERE expense_id = ?');
    $ok = $stmt->execute([$id]);
    if ($ok) {
        require_once __DIR__ . '/audit_controller.php';
        logAudit('delete', 'expense', $id, $old, null);
    }
    return $ok;
}

/**
 * مجموع هزینه‌ها بر اساس دسته‌بندی در بازه تاریخی مشخص.
 */
function getExpenseTotalsByCategory(?string $from = null, ?string $to = null): array {
    global $pdo;
    $sql = 'SELECT category, SUM(amount) AS total, COUNT(*) AS cnt FROM expenses WHERE 1=1';
    $params = [];
    if ($from !== null && $from !== '') {
        $sql .= ' AND expense_date >= :from';
        $params[':from'] = $from;
    }
    if ($to !== null && $to !== '') {
        $sql .= ' AND expense_date <= :to';
        $params[':to'] = $to;
    }
    $sql .= ' GROUP BY category';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    $totals = [];
    foreach ($rows as $row) {
        $totals[$row['category']] = [
            'total' => (float)$row['total'],
            'count' => (int)$row['cnt'],
        ];
    }
    return $totals;
}

function getExpenseTotal(?string $from = null, ?string $to = null): float {
    global $pdo;
    $sql = 'SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE 1=1';
    $params = [];
    if ($from !== null && $from !== '') {
        $sql .= ' AND expense_date >= :from';
        $params[':from'] = $from;
    }
    if ($to !== null && $to !== '') {
        $sql .= ' AND expense_date <= :to';
        $params[':to'] = $to;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (float)$stmt->fetchColumn();
}