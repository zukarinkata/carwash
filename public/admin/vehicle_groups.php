<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAdmin();
require_once __DIR__ . '/../../includes/db.php';
$page_title = 'مدیریت گروه‌های خودرو';
require_once __DIR__ . '/../../includes/header.php';

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'add') {
        $type_group = trim($_POST['type_group']);
        $title = trim($_POST['title']);
        $sort_order = (int)($_POST['sort_order'] ?? 0);
        $price_multiplier = (float)($_POST['price_multiplier'] ?? 1.00);

        if (empty($type_group) || empty($title)) {
            $error = 'کلید و عنوان الزامی است.';
        } else {
            $exists = $pdo->prepare('SELECT type_group FROM vehicle_type_groups WHERE type_group = ?');
            $exists->execute([$type_group]);
            if ($exists->fetch()) {
                $error = 'این کلید قبلاً ثبت شده است.';
            } else {
                $stmt = $pdo->prepare('INSERT INTO vehicle_type_groups (type_group, title, sort_order, price_multiplier, is_active) VALUES (?, ?, ?, ?, 1)');
                $stmt->execute([$type_group, $title, $sort_order, $price_multiplier]);
                $message = 'گروه جدید افزوده شد.';
            }
        }
    } elseif ($action === 'edit') {
        $type_group = $_POST['type_group'];
        $title = trim($_POST['title']);
        $sort_order = (int)$_POST['sort_order'];
        $price_multiplier = (float)$_POST['price_multiplier'];
        $is_active = isset($_POST['is_active']) ? 1 : 0;

        $stmt = $pdo->prepare('UPDATE vehicle_type_groups SET title=?, sort_order=?, price_multiplier=?, is_active=? WHERE type_group=?');
        $stmt->execute([$title, $sort_order, $price_multiplier, $is_active, $type_group]);
        $message = 'تغییرات ذخیره شد.';
    }
}

$groups = $pdo->query('SELECT * FROM vehicle_type_groups ORDER BY sort_order')->fetchAll();
?>

<h2>مدیریت گروه‌های خودرو</h2>
<?php if ($message): ?><div class="alert success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="box">
    <h3><i class="fas fa-plus"></i> افزودن گروه جدید</h3>
    <form method="post" action="<?= BASE_URL ?>/admin/vehicle_groups.php" class="form-inline">
        <input type="hidden" name="action" value="add">
        <input type="text" name="type_group" placeholder="کلید (انگلیسی)" required style="min-width:150px;">
        <input type="text" name="title" placeholder="عنوان (فارسی)" required style="min-width:150px;">
        <input type="number" name="sort_order" placeholder="ترتیب" value="0" min="0" style="width:80px;">
        <input type="number" name="price_multiplier" placeholder="ضریب قیمت" value="1.00" step="0.01" min="0" style="width:100px;">
        <button type="submit" class="btn-primary">افزودن</button>
    </form>
</div>

<table>
    <thead>
        <tr>
            <th>کلید</th>
            <th>عنوان</th>
            <th>ترتیب</th>
            <th>ضریب قیمت</th>
            <th>فعال</th>
            <th>عملیات</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($groups as $g): ?>
    <tr>
        <td><?= $g['type_group'] ?></td>
        <td><?= htmlspecialchars($g['title']) ?></td>
        <td><?= $g['sort_order'] ?></td>
        <td><?= number_format($g['price_multiplier'], 2) ?></td>
        <td><?= $g['is_active'] ? 'بله' : 'خیر' ?></td>
        <td><button onclick='editGroup(<?= json_encode($g) ?>)'>ویرایش</button></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<!-- مودال ویرایش -->
<div id="editModal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:1000;">
    <div style="position:absolute; top:50%; left:50%; transform:translate(-50%,-50%); background:var(--surface-raised); padding:20px; border-radius:8px; width:400px;">
        <form method="post" action="<?= BASE_URL ?>/admin/vehicle_groups.php">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="type_group" id="edit_key">
            <label>عنوان: <input name="title" id="edit_title" class="form-control"></label>
            <label>ترتیب: <input type="number" name="sort_order" id="edit_order" class="form-control"></label>
            <label>ضریب قیمت (نسبت به سواری داخلی): 
                <input type="number" name="price_multiplier" id="edit_multiplier" step="0.01" min="0" class="form-control">
            </label>
            <label><input type="checkbox" name="is_active" id="edit_active"> فعال</label>
            <div style="margin-top:15px;">
                <button type="submit">ذخیره</button>
                <button type="button" onclick="$('#editModal').hide()">انصراف</button>
            </div>
        </form>
    </div>
</div>

<script>
function editGroup(g) {
    $('#edit_key').val(g.type_group);
    $('#edit_title').val(g.title);
    $('#edit_order').val(g.sort_order);
    $('#edit_multiplier').val(g.price_multiplier);
    $('#edit_active').prop('checked', g.is_active == 1);
    $('#editModal').show();
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
