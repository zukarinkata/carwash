<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAdmin();
require_once __DIR__ . '/../../controllers/employee_controller.php';
require_once __DIR__ . '/../../includes/jdf.php';

$page_title = 'مدیریت کارکنان';
require_once __DIR__ . '/../../includes/header.php';

$search = trim($_GET['q'] ?? '');
$includeInactive = isset($_GET['include_inactive']);
$employees = getEmployees(!$includeInactive, $search ?: null);
?>

<div class="page-header">
    <h2><i class="fas fa-user-tie"></i> مدیریت کارکنان</h2>
</div>

<div class="box">
    <form method="get" class="form-inline">
        <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="جستجو (نام، موبایل)">
        <label><input type="checkbox" name="include_inactive" <?= $includeInactive ? 'checked' : '' ?>> شامل غیرفعال‌ها</label>
        <button type="submit" class="btn-primary">فیلتر</button>
    </form>
</div>

<div class="box">
    <h3><i class="fas fa-plus"></i> افزودن کارمند جدید</h3>
    <form id="addEmployeeForm" class="form-inline" style="flex-wrap:wrap;gap:8px;">
        <input type="text" name="first_name" placeholder="نام" required>
        <input type="text" name="last_name" placeholder="نام خانوادگی" required>
        <input type="date" name="employment_date" title="تاریخ استخدام" required>
        <input type="tel" name="mobile_phone" placeholder="09xxxxxxxxx" style="direction:ltr;" pattern="09[0-9]{9}">
        <input type="number" name="monthly_salary" placeholder="حقوق ماهانه" min="0" step="1000" style="width:130px;">
        <input type="number" name="commission_percentage" placeholder="درصد کمیسیون" min="0" max="100" step="0.1" style="width:120px;">
        <input type="text" name="notes" placeholder="توضیحات (اختیاری)">
        <button type="submit" class="btn-success"><i class="fas fa-check"></i> افزودن</button>
    </form>
</div>

<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th>نام و نام خانوادگی</th>
                <th>تاریخ استخدام</th>
                <th>موبایل</th>
                <th>حقوق ماهانه (تومان)</th>
                <th>درصد کمیسیون</th>
                <th>وضعیت</th>
                <th>عملیات</th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($employees)): ?>
            <tr><td colspan="7" style="text-align:center;color:#94a3b8;padding:2rem;">کارمندی یافت نشد</td></tr>
        <?php else: ?>
            <?php foreach ($employees as $emp): ?>
                <tr>
                    <td style="font-weight:600;">
                        <?= htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']) ?>
                    </td>
                    <td style="font-size:0.85rem;"><?= jdate('Y/m/d', strtotime($emp['employment_date'])) ?></td>
                    <td style="direction:ltr;"><?= htmlspecialchars($emp['mobile_phone'] ?? '—') ?></td>
                    <td><?= number_format((float)$emp['monthly_salary']) ?></td>
                    <td><?= rtrim(rtrim(number_format((float)$emp['commission_percentage'], 1), '0'), '.') ?>%</td>
                    <td>
                        <?php if ($emp['is_active']): ?>
                            <span style="background:var(--success-light);color:#34d399;padding:2px 8px;border-radius:12px;font-size:0.75rem;font-weight:600;">فعال</span>
                        <?php else: ?>
                            <span style="background:var(--danger-light);color:#f87171;padding:2px 8px;border-radius:12px;font-size:0.75rem;font-weight:600;">غیرفعال</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <button class="btn-sm btn-primary" onclick='openEditModal(<?= json_encode($emp, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>ویرایش</button>
                        <?php if ($emp['is_active']): ?>
                            <?php $empId = (int)($emp['employee_id'] ?? $emp['id'] ?? 0); ?>
                            <button class="btn-sm btn-danger" onclick="deleteEmployee(<?= $empId ?>)">غیرفعال</button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- مودال ویرایش کارمند -->
<div class="modal-overlay" id="editEmployeeModal">
    <div class="modal-box">
        <h3><i class="fas fa-user-pen"></i> ویرایش کارمند — <span id="editEmployeeName"></span></h3>
        <form id="editEmployeeForm">
            <input type="hidden" id="editEmployeeId">
            <label>نام<input type="text" id="editFirstName" required></label>
            <label>نام خانوادگی<input type="text" id="editLastName" required></label>
            <label>تاریخ استخدام<input type="date" id="editEmploymentDate" required></label>
            <label>موبایل<input type="tel" id="editMobilePhone" style="direction:ltr;" pattern="09[0-9]{9}"></label>
            <label>حقوق ماهانه (تومان)<input type="number" id="editMonthlySalary" min="0" step="1000" required></label>
            <label>درصد کمیسیون<input type="number" id="editCommission" min="0" max="100" step="0.1" required></label>
            <label>توضیحات<input type="text" id="editNotes"></label>
            <div class="modal-btns">
                <button type="submit" class="btn-confirm">ذخیره</button>
                <button type="button" class="btn-close" onclick="closeModal('editEmployeeModal')">انصراف</button>
            </div>
        </form>
    </div>
</div>

<script>
jQueryReady(function($) {
    $('#addEmployeeForm').on('submit', function(e) {
        e.preventDefault();
        const data = { action: 'create' };
        $.each($(this).serializeArray(), function(_, item) { data[item.name] = item.value; });
        postEmployee(data).done(function(json) {
            if (json.ok) location.reload();
            else alert('خطا: ' + (json.msg || ''));
        });
    });

    $('#editEmployeeForm').on('submit', function(e) {
        e.preventDefault();
        var empId = parseInt($('#editEmployeeId').val(), 10);
        if (!empId) {
            alert('شناسه کارمند یافت نشد. لطفاً صفحه را دوباره بارگذاری کنید.');
            return;
        }
        const data = {
            action: 'update',
            id: empId,
            employee_id: empId,
            first_name: $('#editFirstName').val(),
            last_name: $('#editLastName').val(),
            employment_date: $('#editEmploymentDate').val(),
            mobile_phone: $('#editMobilePhone').val(),
            monthly_salary: parseFloat($('#editMonthlySalary').val()) || 0,
            commission_percentage: parseFloat($('#editCommission').val()) || 0,
            notes: $('#editNotes').val() || null
        };
        postEmployee(data).done(function(json) {
            if (json.ok) location.reload();
            else alert('خطا: ' + (json.msg || ''));
        });
    });
});

function postEmployee(data) {
    return $.ajax({
        url: '<?= BASE_URL ?>/api_employees.php',
        method: 'POST',
        contentType: 'application/json',
        dataType: 'json',
        data: JSON.stringify(data),
        beforeSend: function(xhr) {
            xhr.setRequestHeader('X-CSRF-Token', window.CSRF_TOKEN || '');
        }
    });
}

function openEditModal(emp) {
    var empId = emp.employee_id || emp.id || '';
    $('#editEmployeeId').val(empId);
    $('#editEmployeeName').text(emp.first_name + ' ' + emp.last_name);
    $('#editFirstName').val(emp.first_name);
    $('#editLastName').val(emp.last_name);
    $('#editEmploymentDate').val(emp.employment_date);
    $('#editMobilePhone').val(emp.mobile_phone || '');
    $('#editMonthlySalary').val(emp.monthly_salary);
    $('#editCommission').val(emp.commission_percentage);
    $('#editNotes').val(emp.notes || '');
    $('#editEmployeeModal').show().addClass('active');
}

function deleteEmployee(id) {
    if (!confirm('آیا از غیرفعال کردن این کارمند مطمئن هستید؟ سابقه حضور و غیاب او حفظ می‌شود.')) return;
    postEmployee({ action: 'delete', id: id }).done(function(json) {
        if (json.ok) location.reload();
        else alert('خطا: ' + (json.msg || ''));
    });
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
