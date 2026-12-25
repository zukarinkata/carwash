<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAdmin();
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../controllers/inventory_controller.php';

$page_title = 'مدیریت موجودی';
require_once __DIR__ . '/../../includes/header.php';

$categories = getInventoryCategories();
$filterCat = $_GET['category'] ?? '';
$lowStock = isset($_GET['low_stock']);
$items = getInventoryItems($filterCat ?: null, $lowStock);
?>

<div class="page-header">
    <h2><i class="fas fa-boxes-stacked"></i> مدیریت موجودی مصرفی</h2>
</div>

<div class="box">
    <form method="get" class="form-inline">
        <label>دسته:
            <select name="category">
                <option value="">همه</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= htmlspecialchars($cat) ?>" <?= $filterCat === $cat ? 'selected' : '' ?>><?= htmlspecialchars($cat) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label><input type="checkbox" name="low_stock" <?= $lowStock ? 'checked' : '' ?>> فقط کمبود موجودی</label>
        <button type="submit" class="btn-primary">فیلتر</button>
    </form>
</div>

<style>
.inv-form-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 0.75rem 1rem;
    margin-bottom: 0.5rem;
}
.inv-field {
    display: flex;
    flex-direction: column;
    gap: 4px;
    font-size: 0.8rem;
    font-weight: 700;
    color: var(--gray-700);
}
.inv-field input, .inv-field select {
    width: 100%;
    padding: 8px 10px;
    font-size: 0.88rem;
    font-weight: 500;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: var(--surface, #fff);
    color: inherit;
}
.inv-field input:focus {
    outline: none;
    border-color: var(--primary);
    box-shadow: 0 0 0 2px var(--primary-light);
}
.inv-field .inv-hint {
    font-size: 0.68rem;
    font-weight: 500;
    color: var(--gray-600);
}
.inv-field .req { color: #ef4444; }
@media (max-width: 600px) { .inv-form-grid { grid-template-columns: 1fr; } }
</style>

<div class="box">
    <h3><i class="fas fa-plus"></i> افزودن کالای جدید</h3>
    <form id="addItemForm">
        <div class="inv-form-grid">
            <label class="inv-field">
                <span>نام کالا <span class="req">*</span></span>
                <input type="text" name="name" placeholder="مثلاً شامپو کارواش" required>
            </label>
            <label class="inv-field">
                <span>دسته‌بندی</span>
                <input type="text" name="category" placeholder="انتخاب یا تایپ کنید…" list="invCatList">
                <datalist id="invCatList">
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= htmlspecialchars($cat) ?>"></option>
                    <?php endforeach; ?>
                </datalist>
                <span class="inv-hint">مثلاً شوینده، واکس، ابزار</span>
            </label>
            <label class="inv-field">
                <span>واحد شمارش</span>
                <input type="text" name="unit" placeholder="عدد / لیتر / کیلوگرم" value="عدد">
                <span class="inv-hint">مثلاً: عدد، لیتر، کیلوگرم، بسته</span>
            </label>
            <label class="inv-field">
                <span>موجودی اولیه</span>
                <input type="number" name="quantity" placeholder="0" value="0" min="0" step="0.01">
            </label>
            <label class="inv-field">
                <span>حداقل موجودی (هشدار)</span>
                <input type="number" name="min_quantity" placeholder="0" value="0" min="0" step="0.01">
                <span class="inv-hint">با رسیدن به این مقدار، ردیف با رنگ قرمز هشدار می‌دهد</span>
            </label>
            <label class="inv-field">
                <span>قیمت هر واحد (تومان)</span>
                <input type="number" name="cost_per_unit" placeholder="0" value="0" min="0" step="1000">
            </label>
            <label class="inv-field">
                <span>تأمین‌کننده</span>
                <input type="text" name="supplier" placeholder="مثلاً فروشگاه نمونه">
            </label>
            <label class="inv-field">
                <span>توضیحات</span>
                <input type="text" name="notes" placeholder="اختیاری">
            </label>
        </div>
        <div style="margin-top:0.75rem;">
            <button type="submit" class="btn-success"><i class="fas fa-check"></i> افزودن کالا</button>
        </div>
    </form>
</div>

<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th>نام کالا</th>
                <th>دسته</th>
                <th>موجودی</th>
                <th>حداقل</th>
                <th>واحد</th>
                <th>قیمت واحد</th>
                <th>تأمین‌کننده</th>
                <th>وضعیت</th>
                <th>عملیات</th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($items)): ?>
            <tr><td colspan="9" style="text-align:center;color:#94a3b8;padding:2rem;">کالایی یافت نشد</td></tr>
        <?php else: ?>
            <?php foreach ($items as $item): ?>
                <?php $isLow = $item['min_quantity'] > 0 && $item['quantity'] <= $item['min_quantity']; ?>
                <tr style="<?= $isLow ? 'background:var(--danger-light);' : '' ?>">
                    <td style="font-weight:600;"><?= htmlspecialchars($item['name']) ?></td>
                    <td><?= htmlspecialchars($item['category'] ?? '—') ?></td>
                    <td style="font-weight:700;color:<?= $isLow ? '#dc2626' : '#1e293b' ?>;">
                        <?= number_format($item['quantity'], 2) ?>
                    </td>
                    <td><?= number_format($item['min_quantity'], 2) ?></td>
                    <td><?= htmlspecialchars($item['unit']) ?></td>
                    <td><?= number_format($item['cost_per_unit']) ?></td>
                    <td><?= htmlspecialchars($item['supplier'] ?? '—') ?></td>
                    <td>
                        <?php if ($isLow): ?>
                            <span style="background:var(--danger-light);color:#f87171;padding:2px 8px;border-radius:12px;font-size:0.75rem;font-weight:600;">کمبود</span>
                        <?php else: ?>
                            <span style="background:var(--success-light);color:#34d399;padding:2px 8px;border-radius:12px;font-size:0.75rem;font-weight:600;">موجود</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <button class="btn-sm btn-primary" onclick="openTxnModal(<?= $item['item_id'] ?>,'<?= htmlspecialchars($item['name']) ?>')"><i class="fas fa-exchange-alt"></i></button>
                        <button class="btn-sm btn-danger" onclick="deleteItem(<?= $item['item_id'] ?>)"><i class="fas fa-trash"></i></button>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Modal تراکنش -->
<div class="modal-overlay" id="txnModal">
    <div class="modal-box">
        <h3><i class="fas fa-exchange-alt"></i> ثبت تراکنش — <span id="txnItemName"></span></h3>
        <form id="txnForm">
            <input type="hidden" id="txnItemId">
            <label>نوع تراکنش
                <select id="txnType" required>
                    <option value="purchase">خرید (افزایش موجودی)</option>
                    <option value="usage">مصرف (کاهش موجودی)</option>
                    <option value="adjustment">اصلاح موجودی (افزایش)</option>
                </select>
            </label>
            <label>مقدار <span style="font-weight:500;color:var(--gray-600);">(بر حسب واحد کالا، مثلاً لیتر یا عدد)</span><input type="number" id="txnQty" min="0.01" step="0.01" required></label>
            <label>توضیحات<input type="text" id="txnNotes" placeholder="اختیاری — مثلاً نام فروشنده"></label>
            <div class="modal-btns">
                <button type="submit" class="btn-confirm">ثبت</button>
                <button type="button" class="btn-close" onclick="closeModal('txnModal')">انصراف</button>
            </div>
        </form>
    </div>
</div>

<script>
jQueryReady(function($) {
    $('#addItemForm').on('submit', function(e) {
        e.preventDefault();
        const data = { action: 'create' };
        $.each($(this).serializeArray(), function(_, item) { data[item.name] = item.value; });
        $.ajax({
            url: '<?= BASE_URL ?>/api_inventory.php',
            method: 'POST',
            contentType: 'application/json',
            dataType: 'json',
            data: JSON.stringify(data),
            beforeSend: function(xhr) {
                xhr.setRequestHeader('X-CSRF-Token', window.CSRF_TOKEN || '');
            }
        }).done(function(json) {
            if (json.ok) location.reload();
            else alert('خطا: ' + (json.msg || ''));
        });
    });

    $('#txnForm').on('submit', function(e) {
        e.preventDefault();
        const data = {
            action: 'transaction',
            item_id: parseInt($('#txnItemId').val()),
            type: $('#txnType').val(),
            quantity: parseFloat($('#txnQty').val()),
            notes: $('#txnNotes').val() || null
        };
        $.ajax({
            url: '<?= BASE_URL ?>/api_inventory.php',
            method: 'POST',
            contentType: 'application/json',
            dataType: 'json',
            data: JSON.stringify(data),
            beforeSend: function(xhr) {
                xhr.setRequestHeader('X-CSRF-Token', window.CSRF_TOKEN || '');
            }
        }).done(function(json) {
            if (json.ok) location.reload();
            else alert('خطا: ' + (json.msg || ''));
        });
    });
});

function openTxnModal(id, name) {
    $('#txnItemId').val(id);
    $('#txnItemName').text(name);
    $('#txnQty, #txnNotes').val('');
    $('#txnModal').show().addClass('active');
}

function deleteItem(id) {
    if (!confirm('آیا از حذف این کالا مطمئن هستید؟')) return;
    $.ajax({
        url: '<?= BASE_URL ?>/api_inventory.php',
        method: 'POST',
        contentType: 'application/json',
        dataType: 'json',
        data: JSON.stringify({ action: 'delete', id: id }),
        beforeSend: function(xhr) {
            xhr.setRequestHeader('X-CSRF-Token', window.CSRF_TOKEN || '');
        }
    }).done(function(json) {
        if (json.ok) location.reload();
        else alert('خطا: ' + (json.msg || ''));
    });
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
