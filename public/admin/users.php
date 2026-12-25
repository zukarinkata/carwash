<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAdmin();
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/jdf.php';
$page_title = 'مدیریت کاربران';
require_once __DIR__ . '/../../includes/header.php';

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'add') {
            $username = trim($_POST['username']);
            $password = $_POST['password'];
            $role = $_POST['role'];
            $is_active = isset($_POST['is_active']) ? 1 : 0;
            if (empty($username) || empty($password)) {
                $error = 'نام کاربری و رمز عبور الزامی است.';
            } elseif (strlen($password) < 4) {
                $error = 'رمز عبور باید حداقل ۴ کاراکتر باشد.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare('INSERT INTO users (username, password_hash, role, is_active) VALUES (?, ?, ?, ?)');
                $stmt->execute([$username, $hash, $role, $is_active]);
                $message = 'کاربر جدید با موفقیت افزوده شد.';
            }
        } elseif ($action === 'edit') {
            $user_id = (int)$_POST['user_id'];
            $username = trim($_POST['username']);
            $role = $_POST['role'];
            $is_active = isset($_POST['is_active']) ? 1 : 0;
            $new_password = $_POST['new_password'] ?? '';

            if ($user_id == $_SESSION['user_id'] && $is_active == 0) {
                $error = 'نمی‌توانید حساب خود را غیرفعال کنید.';
            } else {
                $sql = 'UPDATE users SET username = ?, role = ?, is_active = ?';
                $params = [$username, $role, $is_active];
                if (!empty($new_password)) {
                    if (strlen($new_password) < 4) {
                        $error = 'رمز عبور جدید باید حداقل ۴ کاراکتر باشد.';
                    } else {
                        $sql .= ', password_hash = ?';
                        $params[] = password_hash($new_password, PASSWORD_DEFAULT);
                    }
                }
                if (empty($error)) {
                    $sql .= ' WHERE user_id = ?';
                    $params[] = $user_id;
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute($params);
                    $message = 'اطلاعات کاربر ویرایش شد.';
                }
            }
        } elseif ($action === 'delete') {
            $user_id = (int)$_POST['user_id'];
            if ($user_id == $_SESSION['user_id']) {
                $error = 'نمی‌توانید حساب خود را حذف کنید.';
            } else {
                $stmt = $pdo->prepare('SELECT COUNT(*) as cnt FROM users WHERE role = "admin" AND is_active = 1');
                $stmt->execute();
                $adminCount = $stmt->fetch()['cnt'];
                $stmt = $pdo->prepare('SELECT role FROM users WHERE user_id = ?');
                $stmt->execute([$user_id]);
                $targetRole = $stmt->fetch()['role'];
                if ($targetRole === 'admin' && $adminCount <= 1) {
                    $error = 'نمی‌توانید آخرین مدیر سیستم را حذف کنید.';
                } else {
                    $stmt = $pdo->prepare('DELETE FROM users WHERE user_id = ?');
                    $stmt->execute([$user_id]);
                    $message = 'کاربر حذف شد.';
                }
            }
        }
    } catch (PDOException $e) {
        $error = 'خطا: ' . $e->getMessage();
    }
}

$search = trim($_GET['q'] ?? '');
if ($search !== '') {
    $keyword = '%' . $search . '%';
    $stmt = $pdo->prepare('SELECT * FROM users WHERE username LIKE ? OR role LIKE ? ORDER BY username');
    $stmt->execute([$keyword, $keyword]);
    $users = $stmt->fetchAll();
} else {
    $users = $pdo->query('SELECT * FROM users ORDER BY username')->fetchAll();
}

$roles = ['admin' => 'مدیر', 'operator' => 'اپراتور', 'technician' => 'تکنسین', 'accountant' => 'حسابدار'];
$adminCount = $pdo->query('SELECT COUNT(*) as cnt FROM users WHERE role = "admin" AND is_active = 1')->fetch()['cnt'];
?>

<h2>مدیریت کاربران</h2>

<?php if ($message): ?><div class="alert success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<!-- آمار سریع -->
<div class="stats-dashboard">
    <div class="stat-card">
        <div class="stat-info">
            <span class="stat-number"><?= count($users) ?></span>
            <span class="stat-label">کل کاربران</span>
        </div>
    </div>
    <div class="stat-card" style="border-right-color:#22c55e;">
        <div class="stat-info">
            <span class="stat-number"><?= $adminCount ?></span>
            <span class="stat-label">مدیران فعال</span>
        </div>
    </div>
</div>

<div class="box">
    <h3><i class="fas fa-plus"></i> افزودن کاربر جدید</h3>
    <form method="post" action="<?= BASE_URL ?>/admin/users.php" class="form-inline">
        <input type="hidden" name="action" value="add">
        <input type="text" name="username" placeholder="نام کاربری" required minlength="3">
        <input type="password" name="password" placeholder="رمز عبور (حداقل ۴ کاراکتر)" required minlength="4">
        <select name="role" required>
            <?php foreach ($roles as $key => $label): ?>
                <option value="<?= $key ?>"><?= $label ?></option>
            <?php endforeach; ?>
        </select>
        <label><input type="checkbox" name="is_active" checked> فعال</label>
        <button type="submit" class="btn-primary">افزودن</button>
    </form>
</div>

<!-- جستجو -->
<div class="box">
    <form method="get" class="form-inline">
        <input type="text" name="q" placeholder="جستجوی نام کاربری..." value="<?= htmlspecialchars($search) ?>">
        <button type="submit" class="btn-secondary">جستجو</button>
        <?php if ($search): ?>
            <a href="<?= BASE_URL ?>/admin/users.php" class="btn">پاک کردن</a>
        <?php endif; ?>
        <span style="color:#94a3b8;font-size:0.85rem;margin-right:auto;"><?= count($users) ?> کاربر یافت شد</span>
    </form>
</div>

<!-- لیست کاربران -->
<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th>شناسه</th>
                <th>نام کاربری</th>
                <th>نقش</th>
                <th>وضعیت</th>
                <th>آخرین ورود</th>
                <th>تاریخ ایجاد</th>
                <th>عملیات</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($users as $u): ?>
            <?php $isCurrentUser = ($u['user_id'] == $_SESSION['user_id']); ?>
            <tr style="<?= $isCurrentUser ? 'background:var(--success-light);' : '' ?>">
                <td><?= $u['user_id'] ?></td>
                <td>
                    <?= htmlspecialchars($u['username']) ?>
                    <?php if ($isCurrentUser): ?>
                        <span style="color:#16a34a;font-size:0.75rem;">(شما)</span>
                    <?php endif; ?>
                </td>
                <td>
                    <span style="padding:2px 8px;border-radius:12px;font-size:0.8rem;background:<?= $u['role'] === 'admin' ? 'var(--primary-light)' : 'var(--gray-100)' ?>;color:<?= $u['role'] === 'admin' ? 'var(--primary)' : 'var(--gray-600)' ?>;">
                        <?= $roles[$u['role']] ?? $u['role'] ?>
                    </span>
                </td>
                <td>
                    <?php if ($u['is_active']): ?>
                        <span style="color:#16a34a;font-weight:600;">فعال</span>
                    <?php else: ?>
                        <span style="color:#dc2626;font-weight:600;">غیرفعال</span>
                    <?php endif; ?>
                </td>
                <td style="font-size:0.85rem;color:var(--gray-500);">
                    <?= !empty($u['last_login']) ? jdate('Y/m/d H:i', strtotime($u['last_login'])) : '<span style="color:#d1d5db;">هرگز</span>' ?>
                </td>
                <td style="font-size:0.85rem;color:var(--gray-500);"><?= jdate('Y/m/d', strtotime($u['created_at'])) ?></td>
                <td>
                    <button onclick='editUser(<?= htmlspecialchars(json_encode($u), ENT_QUOTES, 'UTF-8') ?>)' class="btn-sm btn-primary"><i class="fas fa-pencil"></i></button>
                    <?php if (!$isCurrentUser): ?>
                    <form method="post" action="<?= BASE_URL ?>/admin/users.php" style="display:inline;" onsubmit="return confirm('حذف کاربر <?= htmlspecialchars($u['username']) ?>؟')">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="user_id" value="<?= $u['user_id'] ?>">
                        <button type="submit" class="btn-sm btn-danger"><i class="fas fa-trash"></i></button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($users)): ?>
        <tr><td colspan="7" style="text-align:center;color:#94a3b8;">کاربری یافت نشد.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- مودال ویرایش -->
<div id="editModal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:1000;">
    <div style="position:absolute; top:50%; left:50%; transform:translate(-50%,-50%); background:var(--surface-raised); padding:24px; border-radius:16px; width:420px; box-shadow:0 20px 60px rgba(0,0,0,0.3);">
        <h3 style="margin-bottom:1rem;"><i class="fas fa-user-edit"></i> ویرایش کاربر</h3>
        <form method="post" action="<?= BASE_URL ?>/admin/users.php">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="user_id" id="edit_id">
            <div class="form-col" style="margin-bottom:12px;">
                <label style="font-weight:600;font-size:0.85rem;margin-bottom:4px;display:block;">نام کاربری:</label>
                <input type="text" name="username" id="edit_username" required style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:8px;">
            </div>
            <div class="form-col" style="margin-bottom:12px;">
                <label style="font-weight:600;font-size:0.85rem;margin-bottom:4px;display:block;">رمز عبور جدید (اختیاری):</label>
                <input type="password" name="new_password" id="edit_password" placeholder="فیلد خالی = بدون تغییر" style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:8px;">
            </div>
            <div class="form-col" style="margin-bottom:12px;">
                <label style="font-weight:600;font-size:0.85rem;margin-bottom:4px;display:block;">نقش:</label>
                <select name="role" id="edit_role" required style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:8px;">
                    <?php foreach ($roles as $key => $label): ?>
                        <option value="<?= $key ?>"><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="margin-bottom:16px;">
                <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                    <input type="checkbox" name="is_active" id="edit_active">
                    <span style="font-weight:600;font-size:0.85rem;">فعال</span>
                </label>
            </div>
            <div style="display:flex;gap:8px;">
                <button type="submit" class="btn-primary" style="flex:1;">ذخیره</button>
                <button type="button" class="btn-secondary" onclick="$('#editModal').hide()" style="flex:1;">انصراف</button>
            </div>
        </form>
    </div>
</div>

<script>
function editUser(user) {
    $('#edit_id').val(user.user_id);
    $('#edit_username').val(user.username);
    $('#edit_password').val('');
    $('#edit_role').val(user.role);
    $('#edit_active').prop('checked', user.is_active == 1);
    $('#editModal').show();
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
