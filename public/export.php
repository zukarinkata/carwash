<?php
require_once __DIR__ . '/../includes/auth.php';
requireAccountant();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../controllers/settlement_controller.php';

$page_title = 'خروجی اطلاعات';
require_once __DIR__ . '/../includes/header.php';

$from_default = date('Y-m-01');
$to_default = date('Y-m-d');
?>

<div class="page-header">
    <h2><i class="fas fa-file-export"></i> خروجی اطلاعات</h2>
</div>

<div class="box">
    <h3><i class="fas fa-chart-bar"></i> مراجعات</h3>
    <p style="color:var(--gray-500);font-size:0.85rem;margin-bottom:1rem;">اطلاعات تمام مراجعات در بازه زمانی انتخابی.</p>
    <form method="post" action="export_download.php" class="form-inline" data-type="visits">
        <input type="hidden" name="type" value="visits">
        <label>از:</label>
        <input type="date" name="from" class="export-from" value="<?= htmlspecialchars($from_default) ?>">
        <label>تا:</label>
        <input type="date" name="to" class="export-to" value="<?= htmlspecialchars($to_default) ?>">
        <button type="submit" class="btn-success"><i class="fas fa-download"></i> دانلود اکسل</button>
        <button type="button" class="btn-view" onclick="previewExport(this)"><i class="fas fa-eye"></i> نمایش</button>
    </form>
</div>

<div class="box">
    <h3><i class="fas fa-credit-card"></i> پرداخت‌ها</h3>
    <p style="color:var(--gray-500);font-size:0.85rem;margin-bottom:1rem;">اطلاعات تمام پرداخت‌ها در بازه زمانی انتخابی.</p>
    <form method="post" action="export_download.php" class="form-inline" data-type="payments">
        <input type="hidden" name="type" value="payments">
        <label>از:</label>
        <input type="date" name="from" class="export-from" value="<?= htmlspecialchars($from_default) ?>">
        <label>تا:</label>
        <input type="date" name="to" class="export-to" value="<?= htmlspecialchars($to_default) ?>">
        <button type="submit" class="btn-success"><i class="fas fa-download"></i> دانلود اکسل</button>
        <button type="button" class="btn-view" onclick="previewExport(this)"><i class="fas fa-eye"></i> نمایش</button>
    </form>
</div>

<div class="box">
    <h3><i class="fas fa-car-side"></i> لیست خودروها</h3>
    <p style="color:var(--gray-500);font-size:0.85rem;margin-bottom:1rem;">اطلاعات تمام خودروهای ثبت شده.</p>
    <form method="post" action="export_download.php" class="form-inline" data-type="cars">
        <input type="hidden" name="type" value="cars">
        <button type="submit" class="btn-success"><i class="fas fa-download"></i> دانلود اکسل</button>
        <button type="button" class="btn-view" onclick="previewExport(this)"><i class="fas fa-eye"></i> نمایش</button>
    </form>
</div>

<div class="box">
    <h3><i class="fas fa-coins"></i> تسویه‌های صندوق</h3>
    <p style="color:var(--gray-500);font-size:0.85rem;margin-bottom:1rem;">گزارش تسویه‌های روزانه.</p>
    <form method="post" action="export_download.php" class="form-inline" data-type="settlements">
        <input type="hidden" name="type" value="settlements">
        <label>از:</label>
        <input type="date" name="from" class="export-from" value="<?= htmlspecialchars($from_default) ?>">
        <label>تا:</label>
        <input type="date" name="to" class="export-to" value="<?= htmlspecialchars($to_default) ?>">
        <button type="submit" class="btn-success"><i class="fas fa-download"></i> دانلود اکسل</button>
        <button type="button" class="btn-view" onclick="previewExport(this)"><i class="fas fa-eye"></i> نمایش</button>
    </form>
</div>

<div class="box">
    <h3><i class="fas fa-clock"></i> شیفت‌های کاری</h3>
    <p style="color:var(--gray-500);font-size:0.85rem;margin-bottom:1rem;">گزارش شیفت‌های کاری.</p>
    <form method="post" action="export_download.php" class="form-inline" data-type="shifts">
        <input type="hidden" name="type" value="shifts">
        <label>از:</label>
        <input type="date" name="from" class="export-from" value="<?= htmlspecialchars($from_default) ?>">
        <label>تا:</label>
        <input type="date" name="to" class="export-to" value="<?= htmlspecialchars($to_default) ?>">
        <button type="submit" class="btn-success"><i class="fas fa-download"></i> دانلود اکسل</button>
        <button type="button" class="btn-view" onclick="previewExport(this)"><i class="fas fa-eye"></i> نمایش</button>
    </form>
</div>

<div class="box">
    <h3><i class="fas fa-wallet"></i> تراکنش‌های کیف پول</h3>
    <p style="color:var(--gray-500);font-size:0.85rem;margin-bottom:1rem;">تمام تراکنش‌های واریز/برداشت کیف پول.</p>
    <form method="post" action="export_download.php" class="form-inline" data-type="wallet">
        <input type="hidden" name="type" value="wallet">
        <label>از:</label>
        <input type="date" name="from" class="export-from" value="<?= htmlspecialchars($from_default) ?>">
        <label>تا:</label>
        <input type="date" name="to" class="export-to" value="<?= htmlspecialchars($to_default) ?>">
        <button type="submit" class="btn-success"><i class="fas fa-download"></i> دانلود اکسل</button>
        <button type="button" class="btn-view" onclick="previewExport(this)"><i class="fas fa-eye"></i> نمایش</button>
    </form>
</div>

<style>
.btn-view {
    padding: 8px 16px;
    border: 1px solid var(--primary);
    background: var(--primary-light);
    color: var(--primary);
    border-radius: 8px;
    cursor: pointer;
    font-weight: 600;
    font-size: 0.85rem;
    transition: all 0.2s;
    margin-right: 4px;
}
.btn-view:hover {
    background: var(--primary);
    color: #fff;
}
</style>

<script>
function previewExport(btn) {
    var form = btn.closest('form');
    var type = form.dataset.type;
    var fromEl = form.querySelector('.export-from');
    var toEl = form.querySelector('.export-to');
    var params = 'type=' + encodeURIComponent(type);
    if (fromEl) params += '&from=' + encodeURIComponent(fromEl.value);
    if (toEl) params += '&to=' + encodeURIComponent(toEl.value);
    window.location.href = '<?= BASE_URL ?>/export_view.php?' + params;
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
