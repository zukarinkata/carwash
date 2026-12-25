<?php
require_once __DIR__.'/../../includes/auth.php';
requireAdmin();
require_once __DIR__.'/../../includes/db.php';

$page_title = 'مدیریت تیپ‌ها';
require_once __DIR__.'/../../includes/header.php';

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $name = trim($_POST['name']);
        $multiplier = (float)$_POST['multiplier'];
        $stmt = $pdo->prepare('INSERT INTO tiers (name, multiplier) VALUES (?, ?)');
        $stmt->execute([$name, $multiplier]);
        $message = 'تیپ جدید افزوده شد.';
    } elseif ($action === 'edit') {
        $tier_id = (int)$_POST['tier_id'];
        $name = trim($_POST['name']);
        $multiplier = (float)$_POST['multiplier'];
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        $stmt = $pdo->prepare('UPDATE tiers SET name=?, multiplier=?, is_active=? WHERE tier_id=?');
        $stmt->execute([$name, $multiplier, $is_active, $tier_id]);
        $message = 'تغییرات ذخیره شد.';
    } elseif ($action === 'delete') {
        $tier_id = (int)$_POST['tier_id'];
        $stmt = $pdo->prepare('SELECT COUNT(*) as cnt FROM cars WHERE tier_id = ?');
        $stmt->execute([$tier_id]);
        $usedCount = (int)$stmt->fetch()['cnt'];
        if ($usedCount > 0) {
            $error = "این تیپ توسط {$usedCount} خودرو استفاده شده و قابل حذف نیست. ابتدا تیپ خودروها را تغییر دهید.";
        } else {
            $stmt = $pdo->prepare('DELETE FROM tiers WHERE tier_id=?');
            $stmt->execute([$tier_id]);
            $message = 'تیپ حذف شد.';
        }
    }
}

$tiers = $pdo->query('SELECT * FROM tiers ORDER BY multiplier ASC')->fetchAll();
?>

<h2>مدیریت تیپ‌ها و ضرایب</h2>

<?php if ($message): ?>
    <div class="alert success"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div class="box">
    <h3>افزودن تیپ جدید</h3>
    <form method="post" class="form-inline">
        <input type="hidden" name="action" value="add">
        <input type="text" name="name" placeholder="نام تیپ" required>
        <input type="number" step="0.01" min="0" name="multiplier" placeholder="ضریب" required>
        <button type="submit">افزودن</button>
    </form>
</div>

<div class="table-wrapper">
    <table>
        <thead><tr><th>نام</th><th>ضریب</th><th>وضعیت</th><th>عملیات</th></tr></thead>
        <tbody>
            <?php foreach ($tiers as $t): ?>
            <tr>
                <td><?= htmlspecialchars($t['name']) ?></td>
                <td><?= $t['multiplier'] ?></td>
                <td><?= $t['is_active'] ? 'فعال' : 'غیرفعال' ?></td>
                <td>
                    <button onclick="editTier(<?= htmlspecialchars(json_encode($t)) ?>)">ویرایش</button>
                    <form method="post" style="display:inline;" onsubmit="return confirm('حذف این تیپ؟')">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="tier_id" value="<?= $t['tier_id'] ?>">
                        <button type="submit">حذف</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div id="editModal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%;
     background:rgba(0,0,0,0.5); z-index:1000;">
    <div style="position:absolute; top:50%; left:50%; transform:translate(-50%,-50%);
         background:var(--surface-raised); padding:20px; border-radius:8px; width:400px;">
        <h3>ویرایش تیپ</h3>
        <form method="post">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="tier_id" id="edit_id">
            <label>نام: <input type="text" name="name" id="edit_name" required></label>
            <label>ضریب: <input type="number" step="0.01" min="0" name="multiplier" id="edit_multiplier" required></label>
            <label><input type="checkbox" name="is_active" id="edit_active"> فعال</label>
            <div style="margin-top:15px;">
                <button type="submit">ذخیره</button>
                <button type="button" onclick="$('#editModal').hide()">انصراف</button>
            </div>
        </form>
    </div>
</div>
<script>
function editTier(t) {
    $('#edit_id').val(t.tier_id);
    $('#edit_name').val(t.name);
    $('#edit_multiplier').val(t.multiplier);
    $('#edit_active').prop('checked', t.is_active == 1);
    $('#editModal').show();
}
</script>

<?php require_once __DIR__.'/../../includes/footer.php'; ?>
