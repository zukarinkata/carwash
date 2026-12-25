<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAdmin();
require_once __DIR__ . '/../../includes/db.php';
$page_title = 'مدیریت خدمات';
require_once __DIR__ . '/../../includes/header.php';

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $service_id = (int)($_POST['service_id'] ?? 0);
    $service_name = trim($_POST['service_name'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $duration = (int)($_POST['duration'] ?? 0);
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $requires_manual_price = isset($_POST['requires_manual_price']) ? 1 : 0;

    try {
        if ($action === 'add') {
            $stmt = $pdo->prepare('INSERT INTO services (service_name, category, standard_duration_minutes, is_active, requires_manual_price) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$service_name, $category, $duration, $is_active, $requires_manual_price]);
            $message = 'خدمت جدید با موفقیت افزوده شد.';
        } elseif ($action === 'edit') {
            $stmt = $pdo->prepare('UPDATE services SET service_name=?, category=?, standard_duration_minutes=?, is_active=?, requires_manual_price=? WHERE service_id=?');
            $stmt->execute([$service_name, $category, $duration, $is_active, $requires_manual_price, $service_id]);
            $message = 'خدمت با موفقیت ویرایش شد.';
        } elseif ($action === 'delete') {
            $stmt = $pdo->prepare('SELECT COUNT(*) as cnt FROM visit_services WHERE service_id = ?');
            $stmt->execute([$service_id]);
            $usedCount = (int)$stmt->fetch()['cnt'];
            if ($usedCount > 0) {
                $error = "این خدمت در {$usedCount} مراجعه استفاده شده و قابل حذف نیست.";
            } else {
                $stmt = $pdo->prepare('DELETE FROM services WHERE service_id=?');
                $stmt->execute([$service_id]);
                $message = 'خدمت حذف شد.';
            }
        }
    } catch (PDOException $e) {
        $error = 'خطا: ' . $e->getMessage();
    }
}

$services = $pdo->query('SELECT * FROM services ORDER BY category, service_name')->fetchAll();
?>

<h2>مدیریت خدمات</h2>

<?php if ($message): ?><div class="alert success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="box">
    <h3>افزودن خدمت جدید</h3>
    <form method="post" action="<?= BASE_URL ?>/admin/services.php" class="form-inline">
        <input type="hidden" name="action" value="add">
        <input type="text" name="service_name" placeholder="نام خدمت" required>
        <input type="text" name="category" placeholder="دسته‌بندی">
        <input type="number" name="duration" placeholder="مدت زمان (دقیقه)" min="0">
        <label><input type="checkbox" name="is_active" checked> فعال</label>
        <label title="قیمت بسته به شرایط خودرو توسط اپراتور در زمان پذیرش اعلام می‌شود"><input type="checkbox" name="requires_manual_price"> قیمت دستی (توافقی)</label>
        <button type="submit">افزودن</button>
    </form>
</div>

<div class="table-wrapper">
    <table>
        <thead><tr><th>شناسه</th><th>نام</th><th>دسته</th><th>مدت (دقیقه)</th><th>قیمت</th><th>وضعیت</th><th>عملیات</th></tr></thead>
        <tbody>
        <?php foreach ($services as $s): ?>
        <tr>
            <td><?= $s['service_id'] ?></td>
            <td><?= htmlspecialchars($s['service_name']) ?></td>
            <td><?= htmlspecialchars($s['category']) ?></td>
            <td><?= $s['standard_duration_minutes'] ?></td>
            <td><?= !empty($s['requires_manual_price']) ? '<span style="background:var(--warning-light);color:#b45309;padding:2px 8px;border-radius:12px;font-size:0.72rem;font-weight:700;">توافقی (اپراتور)</span>' : 'طبق تعرفه' ?></td>
            <td><?= $s['is_active'] ? 'فعال' : 'غیرفعال' ?></td>
            <td>
                <button onclick="editService(<?= htmlspecialchars(json_encode($s)) ?>)">ویرایش</button>
                <form method="post" action="<?= BASE_URL ?>/admin/services.php" style="display:inline;" onsubmit="return confirm('حذف خدمت؟')">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="service_id" value="<?= $s['service_id'] ?>">
                    <button type="submit">حذف</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<!-- مودال ویرایش -->
<div id="editModal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:1000;">
    <div style="position:absolute; top:50%; left:50%; transform:translate(-50%,-50%); background:var(--surface-raised); padding:20px; border-radius:8px;">
        <h3>ویرایش خدمت</h3>
        <form method="post" action="<?= BASE_URL ?>/admin/services.php">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="service_id" id="edit_id">
            <label>نام: <input type="text" name="service_name" id="edit_name" required></label>
            <label>دسته: <input type="text" name="category" id="edit_category"></label>
            <label>مدت: <input type="number" name="duration" id="edit_duration" min="0"></label>
            <label><input type="checkbox" name="is_active" id="edit_active"> فعال</label>
            <label><input type="checkbox" name="requires_manual_price" id="edit_manual_price"> قیمت دستی (توافقی)</label>
            <div style="margin-top:10px;">
                <button type="submit">ذخیره</button>
                <button type="button" onclick="$('#editModal').hide()">انصراف</button>
            </div>
        </form>
    </div>
</div>

<script>
function editService(s) {
    $('#edit_id').val(s.service_id);
    $('#edit_name').val(s.service_name);
    $('#edit_category').val(s.category || '');
    $('#edit_duration').val(s.standard_duration_minutes || 0);
    $('#edit_active').prop('checked', s.is_active == 1);
    $('#edit_manual_price').prop('checked', !!(s.requires_manual_price && s.requires_manual_price == 1));
    $('#editModal').show();
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
