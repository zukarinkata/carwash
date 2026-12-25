<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAdmin();
require_once __DIR__ . '/../../includes/db.php';
$page_title = 'مدیریت مدل‌های خودرو';
require_once __DIR__ . '/../../includes/header.php';

$groups = $pdo->query('SELECT * FROM vehicle_type_groups WHERE is_active=1 ORDER BY sort_order')->fetchAll();
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'add') {
            $name = trim($_POST['name']);
            $type_group = $_POST['type_group'];
            if (empty($name) || empty($type_group)) {
                $error = 'نام مدل و گروه الزامی است.';
            } else {
                $stmt = $pdo->prepare('INSERT INTO vehicle_models (name, type_group) VALUES (?, ?)');
                $stmt->execute([$name, $type_group]);
                $message = 'مدل افزوده شد.';
            }
        } elseif ($action === 'bulk_add') {
            $type_group = $_POST['type_group'];
            $names = array_filter(array_map('trim', explode("\n", $_POST['names'])));
            if (empty($type_group) || empty($names)) {
                $error = 'گروه خودرو و حداقل یک نام مدل الزامی است.';
            } else {
                $added = 0;
                $skipped = 0;
                $stmtCheck = $pdo->prepare('SELECT model_id FROM vehicle_models WHERE name = ?');
                $stmtIns = $pdo->prepare('INSERT IGNORE INTO vehicle_models (name, type_group) VALUES (?, ?)');
                foreach ($names as $n) {
                    $n = trim($n);
                    if ($n === '' || $n === '--- مدل‌های جدید را زیر خط اضافه کنید ---' || strpos($n, '---') === 0) continue;
                    $stmtCheck->execute([$n]);
                    if ($stmtCheck->fetch()) {
                        $skipped++;
                    } else {
                        $stmtIns->execute([$n, $type_group]);
                        $added++;
                    }
                }
                $message = "{$added} مدل افزوده شد" . ($skipped > 0 ? " و {$skipped} مدل تکراری رد شد." : ".");
            }
        } elseif ($action === 'edit') {
            $model_id = (int)$_POST['model_id'];
            $name = trim($_POST['name']);
            $type_group = $_POST['type_group'];
            $is_active = isset($_POST['is_active']) ? 1 : 0;
            $stmt = $pdo->prepare('UPDATE vehicle_models SET name=?, type_group=?, is_active=? WHERE model_id=?');
            $stmt->execute([$name, $type_group, $is_active, $model_id]);
            $message = 'مدل ویرایش شد.';
        } elseif ($action === 'delete') {
            $model_id = (int)$_POST['model_id'];
            $stmt = $pdo->prepare('SELECT COUNT(*) as cnt FROM cars WHERE model = (SELECT name FROM vehicle_models WHERE model_id = ?)');
            $stmt->execute([$model_id]);
            $usedCount = (int)$stmt->fetch()['cnt'];
            if ($usedCount > 0) {
                $error = "این مدل در {$usedCount} خودرو ثبت شده و قابل حذف نیست.";
            } else {
                $stmt = $pdo->prepare('DELETE FROM vehicle_models WHERE model_id=?');
                $stmt->execute([$model_id]);
                $message = 'مدل حذف شد.';
            }
        }
    } catch (PDOException $e) {
        $error = 'خطا: ' . $e->getMessage();
    }
}

$search = trim($_GET['q'] ?? '');
if ($search !== '') {
    $keyword = '%' . $search . '%';
    $stmt = $pdo->prepare('SELECT m.*, v.title as group_title FROM vehicle_models m
                           JOIN vehicle_type_groups v ON m.type_group = v.type_group
                           WHERE m.name LIKE ? OR m.type_group LIKE ?
                           ORDER BY v.sort_order, m.name');
    $stmt->execute([$keyword, $keyword]);
    $models = $stmt->fetchAll();
} else {
    $models = $pdo->query('SELECT m.*, v.title as group_title FROM vehicle_models m
                           JOIN vehicle_type_groups v ON m.type_group = v.type_group
                           ORDER BY v.sort_order, m.name')->fetchAll();
}

$groupCounts = $pdo->query('SELECT type_group, COUNT(*) as cnt FROM vehicle_models GROUP BY type_group ORDER BY type_group')->fetchAll(PDO::FETCH_KEY_PAIR);
?>

<h2>مدیریت مدل‌های خودرو</h2>

<?php if ($message): ?><div class="alert success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<!-- آمار گروه‌ها -->
<div class="box" style="display:flex;flex-wrap:wrap;gap:12px;margin-bottom:1rem;">
    <?php foreach ($groups as $g): ?>
        <span style="padding:6px 14px;background:var(--gray-100);border-radius:20px;font-size:0.85rem;">
            <?= htmlspecialchars($g['title']) ?>: <strong><?= $groupCounts[$g['type_group']] ?? 0 ?></strong>
        </span>
    <?php endforeach; ?>
</div>

<!-- افزودن تکی -->
<div class="box">
    <h3><i class="fas fa-plus"></i> افزودن مدل جدید</h3>
    <form method="post" action="<?= BASE_URL ?>/admin/models.php" class="form-inline">
        <input type="hidden" name="action" value="add">
        <input type="text" name="name" placeholder="نام مدل (فارسی یا انگلیسی)" required style="min-width:200px;">
        <select name="type_group" required>
            <option value="">انتخاب گروه</option>
            <?php foreach ($groups as $g): ?>
                <option value="<?= $g['type_group'] ?>"><?= htmlspecialchars($g['title']) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn-primary">افزودن</button>
    </form>
</div>

<!-- افزودن گروهی -->
<div class="box">
    <h3><i class="fas fa-clipboard-list"></i> افزودن گروهی مدل‌ها</h3>
    <p style="color:var(--gray-500);font-size:0.85rem;margin-bottom:1rem;">ابتدا گروه خودرو را انتخاب کنید. مدل‌های موجود نمایش داده می‌شوند و می‌توانید مدل‌های جدید را در انتهای لیست اضافه کنید.</p>
    <form method="post" action="<?= BASE_URL ?>/admin/models.php" id="bulkForm">
        <input type="hidden" name="action" value="bulk_add">
        <div class="form-row">
            <div class="form-col">
                <label>گروه خودرو:</label>
                <select name="type_group" id="bulk_group_select" required style="width:100%;">
                    <option value="">انتخاب گروه</option>
                    <?php foreach ($groups as $g): ?>
                        <option value="<?= $g['type_group'] ?>"><?= htmlspecialchars($g['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="form-col" style="margin-top:1rem;">
            <label>نام مدل‌ها (هر کدام در یک خط):</label>
            <div id="existing_models_info" style="display:none;background:var(--success-light);border:1px solid #bbf7d0;border-radius:8px;padding:10px;margin-bottom:8px;font-size:0.85rem;">
                <strong id="existing_models_count"></strong>
            </div>
            <textarea name="names" id="bulk_names" rows="10" placeholder="مدل‌های جدید را اینجا تایپ کنید..." style="width:100%;font-family:monospace;font-size:0.95rem;line-height:1.8;"></textarea>
            <small style="color:#94a3b8;">مدل‌های موجود خودکار بالای لیست نمایش داده می‌شوند. مدل‌های جدید را در خطوط خالی زیر آنها اضافه کنید.</small>
        </div>
        <button type="submit" class="btn-primary" style="margin-top:12px;">افزودن گروهی</button>
    </form>
</div>

<!-- جستجو -->
<div class="box">
    <form method="get" class="form-inline">
        <input type="text" name="q" placeholder="جستجوی نام مدل..." value="<?= htmlspecialchars($search) ?>">
        <button type="submit" class="btn-secondary">جستجو</button>
        <?php if ($search): ?>
            <a href="<?= BASE_URL ?>/admin/models.php" class="btn">پاک کردن</a>
        <?php endif; ?>
        <span style="color:#94a3b8;font-size:0.85rem;margin-right:auto;"><?= count($models) ?> مدل یافت شد</span>
    </form>
</div>

<!-- لیست مدل‌ها -->
<table>
    <thead><tr><th>مدل</th><th>گروه</th><th>فعال</th><th>عملیات</th></tr></thead>
    <tbody>
    <?php foreach ($models as $m): ?>
    <tr>
        <td><?= htmlspecialchars($m['name']) ?></td>
        <td><?= htmlspecialchars($m['group_title']) ?></td>
        <td><?= $m['is_active'] ? 'بله' : 'خیر' ?></td>
        <td>
            <button onclick='editModel(<?= htmlspecialchars(json_encode($m), ENT_QUOTES, 'UTF-8') ?>)' class="btn-sm"><i class="fas fa-pencil"></i></button>
            <form method="post" action="<?= BASE_URL ?>/admin/models.php" style="display:inline;" onsubmit="return confirm('حذف مدل <?= htmlspecialchars($m['name']) ?>؟')">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="model_id" value="<?= $m['model_id'] ?>">
                <button type="submit" class="btn-sm btn-danger"><i class="fas fa-trash"></i></button>
            </form>
        </td>
    </tr>
    <?php endforeach; ?>
    <?php if (empty($models)): ?>
    <tr><td colspan="4" style="text-align:center;color:#94a3b8;">مدلی یافت نشد.</td></tr>
    <?php endif; ?>
    </tbody>
</table>

<div id="editModal" class="modal-overlay" style="display:none;">
    <div class="modal-box">
        <div class="modal-header">
            <h3><i class="fas fa-pencil"></i> ویرایش مدل</h3>
            <button class="modal-close" onclick="closeModal('editModal')">&times;</button>
        </div>
        <div class="modal-body">
            <form method="post" action="<?= BASE_URL ?>/admin/models.php">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="model_id" id="edit_id">
                <div class="form-group">
                    <label>نام مدل:</label>
                    <input type="text" name="name" id="edit_name" required class="form-control">
                </div>
                <div class="form-group">
                    <label>گروه خودرو:</label>
                    <select name="type_group" id="edit_group" class="form-control">
                        <?php foreach ($groups as $g): ?>
                            <option value="<?= $g['type_group'] ?>"><?= htmlspecialchars($g['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label><input type="checkbox" name="is_active" id="edit_active"> فعال</label>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn-primary">ذخیره</button>
                    <button type="button" class="btn-secondary" onclick="closeModal('editModal')">انصراف</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function editModel(m) {
    $('#edit_id').val(m.model_id);
    $('#edit_name').val(m.name);
    $('#edit_group').val(m.type_group);
    $('#edit_active').prop('checked', m.is_active == 1);
    $('#editModal').css('display', 'flex');
}

jQueryReady(function($) {
    var $groupSelect = $('#bulk_group_select');
    var $textarea = $('#bulk_names');
    var $infoBox = $('#existing_models_info');
    var $infoCount = $('#existing_models_count');

    if (!$groupSelect.length || !$textarea.length) return;

    $groupSelect.on('change', function() {
        var val = this.value;
        if (!val) {
            $textarea.val('').attr('placeholder', 'مدل‌های جدید را اینجا تایپ کنید...');
            $infoBox.hide();
            return;
        }

        $textarea.val('در حال بارگذاری...').prop('disabled', true);

        $.getJSON('<?= BASE_URL ?>/admin/api_models_by_group.php', { type_group: val })
            .done(function(json) {
                $textarea.prop('disabled', false);
                if (json.ok && json.models && json.models.length > 0) {
                    var existing = json.models.join('\n');
                    $textarea.val(existing + '\n\n--- مدل‌های جدید را زیر خط اضافه کنید ---\n').attr('placeholder', '');
                    $infoBox.show();
                    $infoCount.text(json.models.length + ' مدل موجود در این گروه');
                } else {
                    $textarea.val('').attr('placeholder', 'مدل‌های جدید را اینجا تایپ کنید... (هنوز مدلی ثبت نشده)');
                    $infoBox.hide();
                }
            })
            .fail(function() {
                $textarea.prop('disabled', false).val('').attr('placeholder', 'خطا در بارگذاری. دوباره تلاش کنید.');
                $infoBox.hide();
            });
    });
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
