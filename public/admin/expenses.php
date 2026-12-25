<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAdmin();
require_once __DIR__ . '/../../controllers/expense_controller.php';
require_once __DIR__ . '/../../includes/jdf.php';

$page_title = 'مدیریت هزینه‌ها';
require_once __DIR__ . '/../../includes/header.php';

$filterCat = trim($_GET['category'] ?? '');
$filterFrom = trim($_GET['from'] ?? '');
$filterTo = trim($_GET['to'] ?? '');
if ($filterFrom !== '') $filterFrom = normalize_date_input($filterFrom);
if ($filterTo !== '')   $filterTo   = normalize_date_input($filterTo);
$expenses = getExpenses($filterCat ?: null, $filterFrom ?: null, $filterTo ?: null);
$totals = getExpenseTotalsByCategory($filterFrom ?: null, $filterTo ?: null);
$grandTotal = getExpenseTotal($filterFrom ?: null, $filterTo ?: null);
?>

<div class="page-header">
    <h2><i class="fas fa-receipt"></i> مدیریت هزینه‌ها</h2>
</div>

<div class="box">
    <form method="get" class="form-inline">
        <label>دسته:
            <select name="category">
                <option value="">همه</option>
                <?php foreach (EXPENSE_CATEGORY_LABELS as $key => $label): ?>
                    <option value="<?= $key ?>" <?= $filterCat === $key ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>از: <input type="date" name="from" value="<?= htmlspecialchars($filterFrom) ?>"></label>
        <label>تا: <input type="date" name="to" value="<?= htmlspecialchars($filterTo) ?>"></label>
        <button type="submit" class="btn-primary">فیلتر</button>
    </form>
</div>

<div class="box">
    <h3><i class="fas fa-chart-pie"></i> خلاصه هزینه‌ها</h3>
    <table>
        <thead>
            <tr><th>دسته</th><th>تعداد</th><th>مجموع (تومان)</th></tr>
        </thead>
        <tbody>
        <?php if (empty($totals)): ?>
            <tr><td colspan="3" style="text-align:center;color:#94a3b8;padding:1rem;">هزینه‌ای ثبت نشده است</td></tr>
        <?php else: ?>
            <?php foreach (EXPENSE_CATEGORY_LABELS as $key => $label): ?>
                <?php if (isset($totals[$key])): ?>
                    <tr>
                        <td><?= $label ?></td>
                        <td><?= $totals[$key]['count'] ?></td>
                        <td style="font-weight:600;"><?= number_format($totals[$key]['total']) ?></td>
                    </tr>
                <?php endif; ?>
            <?php endforeach; ?>
            <tr style="border-top:2px solid var(--gray-300);">
                <td style="font-weight:700;">جمع کل</td>
                <td></td>
                <td style="font-weight:700;"><?= number_format($grandTotal) ?></td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<div class="box">
    <h3><i class="fas fa-plus"></i> ثبت هزینه جدید</h3>
    <form id="addExpenseForm" class="form-inline" style="flex-wrap:wrap;gap:8px;">
        <input type="text" name="title" placeholder="عنوان هزینه" required>
        <input type="number" name="amount" placeholder="مبلغ (تومان)" min="1" step="1000" required style="width:140px;">
        <select name="category" required>
            <?php foreach (EXPENSE_CATEGORY_LABELS as $key => $label): ?>
                <option value="<?= $key ?>"><?= $label ?></option>
            <?php endforeach; ?>
        </select>
        <input type="date" name="expense_date" value="<?= date('Y-m-d') ?>" required>
        <input type="text" name="notes" placeholder="توضیحات (اختیاری)">
        <button type="submit" class="btn-success"><i class="fas fa-check"></i> ثبت</button>
    </form>
</div>

<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th>عنوان</th>
                <th>مبلغ (تومان)</th>
                <th>دسته</th>
                <th>تاریخ</th>
                <th>توضیحات</th>
                <th>عملیات</th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($expenses)): ?>
            <tr><td colspan="6" style="text-align:center;color:#94a3b8;padding:2rem;">هزینه‌ای یافت نشد</td></tr>
        <?php else: ?>
            <?php foreach ($expenses as $exp): ?>
                <tr>
                    <td style="font-weight:600;"><?= htmlspecialchars($exp['title']) ?></td>
                    <td><?= number_format((float)$exp['amount']) ?></td>
                    <td><?= htmlspecialchars(EXPENSE_CATEGORY_LABELS[$exp['category']] ?? $exp['category']) ?></td>
                    <td style="font-size:0.85rem;"><?= jdate('Y/m/d', strtotime($exp['expense_date'])) ?></td>
                    <td><?= htmlspecialchars($exp['notes'] ?? '—') ?></td>
                    <td>
                        <button class="btn-sm btn-primary" onclick='openExpenseModal(<?= json_encode($exp, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>ویرایش</button>
                        <button class="btn-sm btn-danger" onclick="deleteExpense(<?= (int)$exp['expense_id'] ?>)">حذف</button>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- مودال ویرایش هزینه -->
<div class="modal-overlay" id="editExpenseModal">
    <div class="modal-box">
        <h3><i class="fas fa-pen-to-square"></i> ویرایش هزینه</h3>
        <form id="editExpenseForm">
            <input type="hidden" id="editExpenseId">
            <label>عنوان<input type="text" id="editExpenseTitle" required></label>
            <label>مبلغ (تومان)<input type="number" id="editExpenseAmount" min="1" step="1000" required></label>
            <label>دسته
                <select id="editExpenseCategory">
                    <?php foreach (EXPENSE_CATEGORY_LABELS as $key => $label): ?>
                        <option value="<?= $key ?>"><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>تاریخ<input type="date" id="editExpenseDate" required></label>
            <label>توضیحات<input type="text" id="editExpenseNotes"></label>
            <div class="modal-btns">
                <button type="submit" class="btn-confirm">ذخیره</button>
                <button type="button" class="btn-close" onclick="closeModal('editExpenseModal')">انصراف</button>
            </div>
        </form>
    </div>
</div>

<script>
jQueryReady(function($) {
    $('#addExpenseForm').on('submit', function(e) {
        e.preventDefault();
        const data = { action: 'create' };
        $.each($(this).serializeArray(), function(_, item) { data[item.name] = item.value; });
        postExpense(data).done(function(json) {
            if (json.ok) location.reload();
            else alert('خطا: ' + (json.msg || ''));
        });
    });

    $('#editExpenseForm').on('submit', function(e) {
        e.preventDefault();
        const data = {
            action: 'update',
            id: parseInt($('#editExpenseId').val()),
            title: $('#editExpenseTitle').val(),
            amount: parseFloat($('#editExpenseAmount').val()) || 0,
            category: $('#editExpenseCategory').val(),
            expense_date: $('#editExpenseDate').val(),
            notes: $('#editExpenseNotes').val() || null
        };
        postExpense(data).done(function(json) {
            if (json.ok) location.reload();
            else alert('خطا: ' + (json.msg || ''));
        });
    });
});

function postExpense(data) {
    return $.ajax({
        url: '<?= BASE_URL ?>/api_expenses.php',
        method: 'POST',
        contentType: 'application/json',
        dataType: 'json',
        data: JSON.stringify(data),
        beforeSend: function(xhr) {
            xhr.setRequestHeader('X-CSRF-Token', window.CSRF_TOKEN || '');
        }
    });
}

function openExpenseModal(exp) {
    $('#editExpenseId').val(exp.expense_id);
    $('#editExpenseTitle').val(exp.title);
    $('#editExpenseAmount').val(exp.amount);
    $('#editExpenseCategory').val(exp.category);
    $('#editExpenseDate').val(exp.expense_date);
    $('#editExpenseNotes').val(exp.notes || '');
    $('#editExpenseModal').show().addClass('active');
}

function deleteExpense(id) {
    if (!confirm('آیا از حذف این هزینه مطمئن هستید؟')) return;
    postExpense({ action: 'delete', id: id }).done(function(json) {
        if (json.ok) location.reload();
        else alert('خطا: ' + (json.msg || ''));
    });
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
