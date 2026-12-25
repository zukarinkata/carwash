<?php
/**
 * ابزار مدیریت کاربران (موقت)
 * قابلیت‌ها: ایجاد کاربر جدید | تغییر رمز عبور | فعال/غیرفعال کردن کاربر
 * هشدار: این فایل را بلافاصله پس از استفاده حذف کنید!
 */

require_once __DIR__ . '/../includes/config.php';

// اتصال به پایگاه داده
try {
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    die('<p style="color:red">خطا در اتصال به پایگاه داده: ' . $e->getMessage() . '</p>');
}

$message = '';
$error   = '';

// لیست نقش‌های معتبر
$roles = ['admin' => 'مدیر', 'operator' => 'اپراتور', 'technician' => 'تکنسین', 'accountant' => 'حسابدار'];

// ------------------- پردازش فرم‌ها -------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1) ایجاد کاربر جدید
    if ($action === 'create') {
        $username  = trim($_POST['username'] ?? '');
        $password  = trim($_POST['password'] ?? '');
        $role      = $_POST['role'] ?? 'operator';
        $is_active = isset($_POST['is_active']) ? 1 : 0;

        if ($username === '' || $password === '') {
            $error = 'نام کاربری و رمز عبور نمی‌توانند خالی باشند.';
        } elseif (!array_key_exists($role, $roles)) {
            $error = 'نقش انتخاب‌شده نامعتبر است.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare('INSERT INTO users (username, password_hash, role, is_active) VALUES (?, ?, ?, ?)');
            try {
                $stmt->execute([$username, $hash, $role, $is_active]);
                $message = "کاربر «<strong>$username</strong>» با موفقیت ایجاد شد.";
            } catch (PDOException $e) {
                if ($e->getCode() == 23000) {
                    $error = "نام کاربری «$username» قبلاً وجود دارد.";
                } else {
                    $error = 'خطا: ' . $e->getMessage();
                }
            }
        }
    }
    // 2) تغییر رمز عبور
    elseif ($action === 'change_password') {
        $username    = trim($_POST['username'] ?? '');
        $newPassword = trim($_POST['new_password'] ?? '');

        if ($username === '' || $newPassword === '') {
            $error = 'نام کاربری و رمز عبور جدید نمی‌توانند خالی باشند.';
        } else {
            // بررسی وجود کاربر
            $stmt = $pdo->prepare('SELECT user_id FROM users WHERE username = ?');
            $stmt->execute([$username]);
            if (!$stmt->fetch()) {
                $error = "کاربری با نام «$username» یافت نشد.";
            } else {
                $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare('UPDATE users SET password_hash = ? WHERE username = ?');
                $stmt->execute([$hash, $username]);
                $message = "رمز عبور کاربر «<strong>$username</strong>» با موفقیت تغییر یافت.";
            }
        }
    }
    // 3) تغییر وضعیت فعال/غیرفعال
    elseif ($action === 'toggle_active') {
        $username = trim($_POST['username'] ?? '');
        $stmt = $pdo->prepare('SELECT user_id, is_active FROM users WHERE username = ?');
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        if (!$user) {
            $error = "کاربری با نام «$username» یافت نشد.";
        } else {
            $newStatus = $user['is_active'] ? 0 : 1;
            $stmt = $pdo->prepare('UPDATE users SET is_active = ? WHERE username = ?');
            $stmt->execute([$newStatus, $username]);
            $statusText = $newStatus ? 'فعال' : 'غیرفعال';
            $message = "وضعیت کاربر «<strong>$username</strong>» به <strong>$statusText</strong> تغییر یافت.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>مدیریت کاربران (موقت)</title>
    <style>
        body { font-family: Tahoma, sans-serif; background: #f5f5f5; padding: 20px; }
        .container { max-width: 700px; margin: 0 auto; }
        .box { background: white; padding: 20px; border-radius: 8px; margin-bottom: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        h3 { margin-top: 0; }
        label { display: block; margin-bottom: 10px; font-weight: bold; }
        input, select { width: 100%; padding: 8px; margin-top: 5px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; }
        button { padding: 10px 20px; background: #3498db; color: white; border: none; border-radius: 4px; cursor: pointer; margin-top: 10px; }
        button:hover { background: #2980b9; }
        .alert { padding: 10px; border-radius: 4px; margin-bottom: 15px; }
        .success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .warning { background: #fff3cd; color: #856404; border: 1px solid #ffeeba; margin-top: 30px; padding: 15px; border-radius: 8px; }
        hr { margin: 20px 0; }
    </style>
</head>
<body>

<div class="container">
    <h2>ابزار مدیریت کاربران (موقت)</h2>

    <?php if ($message): ?>
        <div class="alert success"><?= $message ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert error"><?= $error ?></div>
    <?php endif; ?>

    <!-- فرم ایجاد کاربر جدید -->
    <div class="box">
        <h3>ایجاد کاربر جدید</h3>
        <form method="post">
            <input type="hidden" name="action" value="create">
            <label>نام کاربری: <input type="text" name="username" required></label>
            <label>رمز عبور: <input type="password" name="password" required></label>
            <label>نقش:
                <select name="role">
                    <?php foreach ($roles as $key => $label): ?>
                        <option value="<?= $key ?>"><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label><input type="checkbox" name="is_active" checked> فعال</label>
            <button type="submit">ایجاد کاربر</button>
        </form>
    </div>

    <!-- فرم تغییر رمز عبور -->
    <div class="box">
        <h3>تغییر رمز عبور</h3>
        <form method="post">
            <input type="hidden" name="action" value="change_password">
            <label>نام کاربری: <input type="text" name="username" required></label>
            <label>رمز عبور جدید: <input type="password" name="new_password" required></label>
            <button type="submit">تغییر رمز عبور</button>
        </form>
    </div>

    <!-- فرم فعال/غیرفعال کردن کاربر -->
    <div class="box">
        <h3>فعال / غیرفعال کردن کاربر</h3>
        <form method="post">
            <input type="hidden" name="action" value="toggle_active">
            <label>نام کاربری: <input type="text" name="username" required></label>
            <button type="submit">تغییر وضعیت</button>
        </form>
    </div>

    <div class="warning">
        <strong><i class="fas fa-triangle-exclamation"></i> هشدار امنیتی:</strong> این فایل یک ابزار موقت است. لطفاً پس از انجام تغییرات، آن را از سرور حذف کنید.
    </div>
</div>

</body>
</html>