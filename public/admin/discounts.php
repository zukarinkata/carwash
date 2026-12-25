<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAdmin();
require_once __DIR__ . '/../../controllers/discount_controller.php';
require_once __DIR__ . '/../../includes/jdf.php';

$page_title = 'مدیریت تخفیفات';
require_once __DIR__ . '/../../includes/header.php';

$discounts = getDiscounts();
$customers = findDiscountTargetCandidates('', 50);
?>

<div class="page-header">
    <h2><i class="fas fa-tags"></i> مدیریت تخفیفات و کوپنها</h2>
</div>

<div class="box">
    <h3><i class="fas fa-plus"></i> ایجاد کوپن تخفیف</h3>
    <form id="addDiscountForm" class="form-inline" style="flex-wrap:wrap;gap:8px;">
        <input type="text" name="code" placeholder="کد (مثلاً SUMMER20)" required style="text-transform:uppercase;direction:ltr;min-width:120px;">
        <select name="type">
            <option value="percentage">درصدی</option>
            <option value="fixed">مبلغ ثابت (تومان)</option>
        </select>
        <input type="number" name="value" placeholder="مقدار" required min="1" style="width:80px;">
        <input type="number" name="max_uses" placeholder="سقف استفاده" min="1" style="width:100px;">
        <input type="date" name="valid_from" title="از تاریخ">
        <input type="date" name="valid_to" title="تا تاریخ">
        <button type="submit" class="btn-success"><i class="fas fa-check"></i> ایجاد</button>
    </form>
</div>

<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th>کد</th>
                <th>نوع</th>
                <th>مقدار</th>
                <th>استفاده شده</th>
                <th>سقف</th>
                <th>از تاریخ</th>
                <th>تا تاریخ</th>
                <th>مخاطب خاص</th>
                <th>وضعیت</th>
                <th>عملیات</th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($discounts)): ?>
            <tr><td colspan="10" style="text-align:center;color:#94a3b8;padding:2rem;">کوپنی ثبت نشده است</td></tr>
        <?php else: ?>
            <?php foreach ($discounts as $d): ?>
                <tr>
                    <td style="font-weight:700;direction:ltr;font-family:monospace;"><?= htmlspecialchars($d['code']) ?></td>
                    <td><?= $d['type'] === 'percentage' ? 'درصدی' : 'مبلغ ثابت' ?></td>
                    <td><?= $d['type'] === 'percentage' ? $d['value'] . '%' : number_format($d['value']) . ' تومان' ?></td>
                    <td><?= $d['used_count'] ?></td>
                    <td><?= $d['max_uses'] !== null ? $d['max_uses'] : 'نامحدود' ?></td>
                    <td style="font-size:0.8rem;"><?= $d['valid_from'] ? jdate('Y/m/d', strtotime($d['valid_from'])) : '—' ?></td>
                    <td style="font-size:0.8rem;"><?= $d['valid_to'] ? jdate('Y/m/d', strtotime($d['valid_to'])) : '—' ?></td>
                    <td><?= (int)($d['target_count'] ?? 0) > 0 ? (int)$d['target_count'] . ' مشتری' : 'عمومی' ?></td>
                    <td>
                        <?php if ($d['is_active']): ?>
                            <span style="background:var(--success-light);color:#34d399;padding:2px 8px;border-radius:12px;font-size:0.75rem;font-weight:600;">فعال</span>
                        <?php else: ?>
                            <span style="background:var(--danger-light);color:#f87171;padding:2px 8px;border-radius:12px;font-size:0.75rem;font-weight:600;">غیرفعال</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <button class="btn-sm btn-primary" onclick="toggleDiscount(<?= $d['discount_id'] ?>,<?= $d['is_active'] ? 0 : 1 ?>)"><?= $d['is_active'] ? 'غیرفعال' : 'فعال' ?></button>
                        <button class="btn-sm" onclick="selectDiscountForTargets(<?= $d['discount_id'] ?>)">مخاطب‌ها</button>
                        <button class="btn-sm btn-success" onclick="sendDiscount(<?= $d['discount_id'] ?>)">ارسال</button>
                        <button class="btn-sm btn-danger" onclick="deleteDiscount(<?= $d['discount_id'] ?>)"><i class="fas fa-trash"></i></button>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<div class="box" style="margin-top:1rem;">
    <h3><i class="fas fa-user-tag"></i> ارسال کد به مشتریان خاص</h3>
    <p style="color:var(--gray-500);font-size:0.9rem;">اگر برای یک کد مخاطب تعریف شود، همان کد فقط برای همان مشتری/خودرو معتبر خواهد بود. کدهای بدون مخاطب عمومی می‌مانند.</p>
    <form id="targetForm" class="form-inline" style="flex-wrap:wrap;gap:8px;margin-bottom:1rem;">
        <select name="discount_id" id="targetDiscount" required onchange="loadTargets()">
            <option value="">انتخاب کد تخفیف</option>
            <?php foreach ($discounts as $d): ?>
                <option value="<?= (int)$d['discount_id'] ?>"><?= htmlspecialchars($d['code']) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="car_id" style="min-width:240px;">
            <option value="">انتخاب مشتری/خودرو</option>
            <?php foreach ($customers as $c): ?>
                <option value="<?= (int)$c['car_id'] ?>"><?= htmlspecialchars(($c['plate_number'] ?? '') . ' - ' . ($c['owner_name'] ?? '') . ' - ' . ($c['phone_number'] ?? '')) ?></option>
            <?php endforeach; ?>
        </select>
        <input type="text" name="phone_number" placeholder="یا شماره موبایل" style="direction:ltr;min-width:150px;">
        <button type="submit" class="btn-primary">افزودن مخاطب</button>
        <button type="button" class="btn-success" onclick="sendSelectedDiscount()">ارسال کد به مخاطب‌ها</button>
    </form>
    <div id="targetsBox" style="color:var(--gray-500);">برای مشاهده مخاطب‌ها یک کد را انتخاب کنید.</div>
</div>

<script>
jQueryReady(function($) {
    $('#addDiscountForm').on('submit', function(e) {
        e.preventDefault();
        const data = { action: 'create' };
        $.each($(this).serializeArray(), function(_, item) { if (item.value) data[item.name] = item.value; });
        postDiscount(data).done(function(json) {
            if (json.ok) location.reload();
            else alert('خطا: ' + (json.msg || ''));
        });
    });

    $('#targetForm').on('submit', function(e) {
        e.preventDefault();
        const data = { action: 'add_target' };
        $.each($(this).serializeArray(), function(_, item) { if (item.value) data[item.name] = item.value; });
        postDiscount(data).done(function(json) {
            alert(json.msg || (json.ok ? 'ثبت شد' : 'خطا'));
            if (json.ok) loadTargets();
        });
    });
});

function postDiscount(data) {
    return $.ajax({
        url: '<?= BASE_URL ?>/api_discounts.php',
        method: 'POST',
        contentType: 'application/json',
        dataType: 'json',
        data: JSON.stringify(data),
        beforeSend: function(xhr) {
            xhr.setRequestHeader('X-CSRF-Token', window.CSRF_TOKEN || '');
        }
    });
}

function toggleDiscount(id, newState) {
    postDiscount({ action: 'update', id: id, is_active: newState }).done(function(json) {
        if (json.ok) location.reload();
        else alert('خطا');
    });
}

function deleteDiscount(id) {
    if (!confirm('آیا از حذف این کوپن مطمئن هستید؟')) return;
    postDiscount({ action: 'delete', id: id }).done(function(json) {
        if (json.ok) location.reload();
        else alert('خطا');
    });
}

function selectDiscountForTargets(id) {
    $('#targetDiscount').val(id);
    loadTargets();
    $('#targetForm')[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
}

function loadTargets() {
    const id = $('#targetDiscount').val();
    const $box = $('#targetsBox');
    if (!id) { $box.text('برای مشاهده مخاطب‌ها یک کد را انتخاب کنید.'); return; }
    $.getJSON('<?= BASE_URL ?>/api_discounts.php', { action: 'targets', discount_id: id })
        .done(function(json) {
            if (!json.ok || !json.data.length) { $box.html('<span style="color:var(--gray-500);">مخاطبی برای این کد ثبت نشده است؛ کد عمومی است.</span>'); return; }
            $box.html('<table><thead><tr><th>خودرو</th><th>مالک</th><th>موبایل</th><th>عملیات</th></tr></thead><tbody>' + json.data.map(t => `
                <tr><td>${escapeHtml(t.plate_number || '—')}</td><td>${escapeHtml(t.owner_name || '—')}</td><td style="direction:ltr;">${escapeHtml(t.phone_number || '—')}</td><td><button class="btn-sm btn-danger" onclick="deleteTarget(${Number(t.id)})">حذف</button></td></tr>
            `).join('') + '</tbody></table>');
        });
}

function deleteTarget(id) {
    postDiscount({ action: 'delete_target', target_id: id })
        .done(function(json) { if (json.ok) loadTargets(); else alert(json.msg || 'خطا'); });
}

function sendSelectedDiscount() {
    const id = parseInt($('#targetDiscount').val()) || 0;
    if (!id) { alert('ابتدا کد تخفیف را انتخاب کنید'); return; }
    sendDiscount(id);
}

function sendDiscount(id) {
    postDiscount({ action: 'send_discount', discount_id: id })
        .done(function(json) { alert(json.msg || (json.ok ? 'در صف ارسال قرار گرفت' : 'خطا')); });
}

function escapeHtml(str) {
    return String(str || '').replace(/[&<>'"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#039;','"':'&quot;'}[c]));
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
