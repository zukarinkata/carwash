<?php
require_once __DIR__.'/../includes/auth.php';
requireLogin();
require_once __DIR__.'/../includes/plate_helper.php';
require_once __DIR__.'/../controllers/car_controller.php';
require_once __DIR__.'/../controllers/customer_controller.php';

$page_title = 'بانک خودروها';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_car_id'])) {
    $car_id = (int)$_POST['edit_car_id'];
    $data = [
        'plate_number' => trim($_POST['plate_number']),
        'model'        => trim($_POST['model'] ?? ''),
        'color'        => trim($_POST['color'] ?? ''),
        'owner_name'   => trim($_POST['owner_name'] ?? ''),
        'phone_number' => trim($_POST['phone_number'] ?? ''),
        'notes'        => trim($_POST['notes'] ?? ''),
    ];
    if (isset($_POST['tier_id'])) $data['tier_id'] = $_POST['tier_id'];
    if (isset($_POST['type_group'])) $data['type_group'] = $_POST['type_group'];
    updateCar($car_id, $data);
    header('Location: all_cars.php?page=' . ($_GET['page'] ?? 1));
    exit;
}

require_once __DIR__.'/../includes/header.php';

$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 50;
$cars = getAllCarsPaginated($page, $perPage);
$total = getTotalCarsCount();
$totalPages = ceil($total / $perPage);

$groups = $pdo->query('SELECT * FROM vehicle_type_groups WHERE is_active=1 ORDER BY sort_order')->fetchAll();
$groupTitles = [];
foreach ($groups as $g) { $groupTitles[$g['type_group']] = $g['title']; }
$tiers = getAllTiers();
$models = getAllVehicleModels();
$showTiers = isTierPricingActive();
?>

<div class="page-header">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1rem;">
        <h2><i class="fas fa-car"></i> بانک خودروها (<?= number_format($total) ?> خودرو)</h2>
        <div class="action-buttons">
            <a href="customers.php" class="btn-outline btn-sm"><i class="fas fa-users"></i> بانک مشتریان</a>
            <a href="reception.php?tab=cars" class="btn-success btn-sm"><i class="fas fa-plus"></i> افزودن خودرو</a>
        </div>
    </div>
</div>

<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>پلاک</th>
                <th>مدل</th>
                <th>رنگ</th>
                <th>گروه خودرو</th>
                <?php if ($showTiers): ?><th>تیپ</th><?php endif; ?>
                <th>مالک / مشتری</th>
                <th>تلفن</th>
                <th>کیف پول</th>
                <th>عملیات</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($cars as $i => $car): ?>
            <tr>
                <td class="text-muted" style="font-size:0.8rem;"><?= ($page - 1) * $perPage + $i + 1 ?></td>
                <td><?= plateHtml($car['plate_number'] ?? '', 'sm') ?></td>
                <td><?= htmlspecialchars($car['model'] ?? '') ?></td>
                <td><?= htmlspecialchars($car['color'] ?? '') ?></td>
                <td><span style="background:var(--primary-light);color:var(--primary);padding:2px 8px;border-radius:6px;font-size:0.72rem;font-weight:600;"><?= htmlspecialchars($groupTitles[$car['type_group']] ?? $car['type_group'] ?? '—') ?></span></td>
                <?php if ($showTiers): ?><td><span style="background:var(--purple-light);color:var(--purple);padding:2px 8px;border-radius:6px;font-size:0.72rem;font-weight:600;"><?= htmlspecialchars($car['tier_name'] ?? '—') ?></span></td><?php endif; ?>
                <td>
                    <?= htmlspecialchars($car['owner_name'] ?? '') ?>
                    <?php if (!empty($car['customer_id'])): ?>
                        <div style="margin-top:3px;display:flex;gap:4px;flex-wrap:wrap;align-items:center;">
                            <a href="customer.php?customer_id=<?= (int)$car['customer_id'] ?>" style="font-size:0.7rem;color:var(--primary);text-decoration:none;font-weight:700;">پروفایل مشتری</a>
                            <?php if ((int)($car['customer_car_count'] ?? 1) > 1): ?>
                                <span style="background:var(--warning-light);color:#b45309;padding:1px 6px;border-radius:6px;font-size:0.68rem;font-weight:700;"><?= (int)$car['customer_car_count'] ?> خودرو</span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </td>
                <td>
                    <div style="direction:ltr;text-align:left;"><?= htmlspecialchars($car['phone_number'] ?? '') ?></div>
                    <?php if (!empty($car['phone_number'])): ?>
                        <a href="customers.php?q=<?= urlencode($car['phone_number']) ?>" style="font-size:0.7rem;color:var(--primary);text-decoration:none;">خودروهای این مشتری</a>
                    <?php endif; ?>
                </td>
                <td style="font-weight:600;color:var(--success);"><?= number_format($car['wallet_balance'] ?? 0) ?></td>
                <td>
                    <div class="action-buttons">
                        <a href="reception.php?tab=visit&car_id=<?= $car['car_id'] ?>" class="btn-sm btn-success">مراجعه</a>
                        <a href="car_history.php?car_id=<?= $car['car_id'] ?>" class="btn-sm btn-outline">تاریخچه</a>
                        <button class="action-btn edit" data-car="<?= htmlspecialchars(json_encode($car), ENT_QUOTES, 'UTF-8') ?>" title="ویرایش"><i class="fas fa-pencil"></i></button>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if ($totalPages > 1): ?>
<div class="pagination">
    <?php if ($page > 1): ?>
        <a href="?page=<?= $page - 1 ?>">« قبلی</a>
    <?php endif; ?>
    <?php
    $start = max(1, $page - 3);
    $end = min($totalPages, $page + 3);
    if ($start > 1): ?><a href="?page=1">۱</a><?php if ($start > 2): ?><span style="padding:0.4rem;color:var(--gray-400);">...</span><?php endif; endif;
    for ($i = $start; $i <= $end; $i++): ?>
        <a href="?page=<?= $i ?>" class="<?= $i == $page ? 'active' : '' ?>"><?= $i ?></a>
    <?php endfor;
    if ($end < $totalPages): ?><?php if ($end < $totalPages - 1): ?><span style="padding:0.4rem;color:var(--gray-400);">...</span><?php endif; ?><a href="?page=<?= $totalPages ?>"><?= $totalPages ?></a><?php endif;
    ?>
    <?php if ($page < $totalPages): ?>
        <a href="?page=<?= $page + 1 ?>">بعدی »</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- مودال ویرایش -->
<div id="editCarModal" class="modal-overlay" style="display:none;">
    <div class="modal-box" style="max-width:550px;">
        <div class="modal-header">
            <h3><i class="fas fa-pencil"></i> ویرایش خودرو</h3>
            <button class="modal-close" onclick="closeModal('editCarModal')">&times;</button>
        </div>
        <div class="modal-body">
            <form method="post" id="editCarForm">
                <input type="hidden" name="edit_car_id" id="edit_car_id">
                <div class="form-group">
                    <label>پلاک:</label>
                    <input type="text" name="plate_number" id="edit_plate" required class="form-control" style="direction:ltr;text-align:center;">
                </div>
                <div class="form-group">
                    <label>مدل:</label>
                    <input type="text" name="model" id="edit_model" list="model-list-edit" required class="form-control">
                    <datalist id="model-list-edit">
                        <?php foreach ($models as $m): ?>
                            <option value="<?= htmlspecialchars($m['name']) ?>">
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div class="form-row">
                    <div class="form-col">
                        <label>رنگ:</label>
                        <input type="text" name="color" id="edit_color">
                    </div>
                    <div class="form-col">
                        <label>گروه خودرو:</label>
                        <select name="type_group" id="edit_type_group">
                            <?php foreach ($groups as $g): ?>
                                <option value="<?= $g['type_group'] ?>"><?= htmlspecialchars($g['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <?php if ($showTiers): ?>
                    <div class="form-col">
                        <label>تیپ:</label>
                        <select name="tier_id" id="edit_tier">
                            <option value="">بدون تیپ</option>
                            <?php foreach ($tiers as $t): ?>
                                <option value="<?= $t['tier_id'] ?>"><?= htmlspecialchars($t['name']) ?> (×<?= $t['multiplier'] ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                    <div class="form-col">
                        <label>مالک:</label>
                        <input type="text" name="owner_name" id="edit_owner">
                    </div>
                </div>
                <div class="form-group">
                    <label>تلفن:</label>
                    <input type="text" name="phone_number" id="edit_phone" style="direction:ltr;text-align:left;">
                </div>
                <div class="form-group">
                    <label>یادداشت:</label>
                    <textarea name="notes" id="edit_notes" rows="2"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn-primary">ذخیره</button>
                    <button type="button" class="btn-secondary" onclick="closeModal('editCarModal')">انصراف</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
jQueryReady(function($) {
    $('.action-btn.edit').on('click', function() {
        const car = JSON.parse($(this).attr('data-car'));
        $('#edit_car_id').val(car.car_id);
        $('#edit_plate').val(car.plate_number || '');
        $('#edit_model').val(car.model || '');
        $('#edit_color').val(car.color || '');
        $('#edit_type_group').val(car.type_group || 'passenger_domestic');
        $('#edit_tier').val(car.tier_id || '');
        $('#edit_owner').val(car.owner_name || '');
        $('#edit_phone').val(car.phone_number || '');
        $('#edit_notes').val(car.notes || '');
        $('#editCarModal').css('display', 'flex');
    });
});
</script>

<?php require_once __DIR__.'/../includes/footer.php'; ?>
