<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

if (isLoggedIn()) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if (!empty($username) && !empty($password)) {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ?');
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            if (isset($user['is_active']) && !$user['is_active']) {
                $error = 'حساب کاربری شما غیرفعال شده است.';
            } else {
                $pdo->prepare('UPDATE users SET last_login = NOW() WHERE user_id = ?')->execute([$user['user_id']]);
                loginUser($user);
                header('Location: ' . BASE_URL . '/index.php');
                exit;
            }
        } else {
            $error = 'نام کاربری یا رمز عبور اشتباه است.';
        }
    } else {
        $error = 'لطفاً نام کاربری و رمز عبور را وارد کنید.';
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=1180">
    <meta name="theme-color" content="#0b1220">
    <title>ورود به سامانه کارواش</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
    <style>
        body {
            background:
                radial-gradient(900px 500px at 80% -10%, rgba(249,115,22,0.12), transparent 60%),
                radial-gradient(800px 500px at 15% 110%, rgba(59,130,246,0.1), transparent 60%),
                linear-gradient(135deg, #070d18 0%, #14213d 50%, #0b1220 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1rem;
        }
        .login-card {
            background: var(--surface-raised);
            border: 1px solid var(--gray-200);
            border-radius: 20px;
            padding: 2.5rem 2rem;
            width: 100%;
            max-width: 400px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.55);
        }
        .login-logo {
            text-align: center;
            margin-bottom: 1.5rem;
        }
        .login-logo .icon {
            font-size: 3rem;
            display: block;
            margin-bottom: 0.5rem;
            color: var(--primary);
        }
        .login-logo h1 {
            font-size: 1.5rem;
            font-weight: 800;
            color: var(--gray-900);
            margin: 0;
        }
        .login-logo p {
            color: var(--gray-400);
            font-size: 0.85rem;
            margin-top: 0.3rem;
        }
        .login-form .form-group {
            margin-bottom: 1.2rem;
        }
        .login-form .form-group label {
            font-size: 0.85rem;
            font-weight: 600;
            color: var(--gray-600);
            margin-bottom: 0.4rem;
            display: block;
        }
        .login-form .form-group input {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 2px solid var(--gray-200);
            border-radius: 12px;
            font-size: 1rem;
            font-family: inherit;
            transition: all 0.2s;
            background: var(--surface);
            color: var(--gray-800);
        }
        .login-form .form-group input:focus {
            border-color: var(--primary);
            outline: none;
            box-shadow: 0 0 0 4px rgba(249,115,22,0.18);
        }
        .login-form button[type="submit"] {
            width: 100%;
            padding: 0.8rem;
            font-size: 1rem;
            font-weight: 700;
            border-radius: 12px;
            margin-top: 0.5rem;
        }
        .login-error {
            background: var(--danger-light);
            color: var(--danger);
            padding: 0.7rem 1rem;
            border-radius: 10px;
            margin-bottom: 1rem;
            font-size: 0.85rem;
            font-weight: 500;
            text-align: center;
            border: 1px solid rgba(248,113,113,0.35);
        }
    </style>
</head>
<body>
    <div class="login-card">
        <div class="login-logo">
            <span class="icon"><i class="fas fa-car"></i></span>
            <h1>سامانه کارواش</h1>
            <p>ورود به پنل مدیریت</p>
        </div>

        <?php if ($error): ?>
            <div class="login-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="post" class="login-form">
            <?= csrfField() ?>
            <div class="form-group">
                <label>نام کاربری</label>
                <input type="text" name="username" required autofocus placeholder="نام کاربری خود را وارد کنید">
            </div>
            <div class="form-group">
                <label>رمز عبور</label>
                <input type="password" name="password" required placeholder="رمز عبور">
            </div>
            <button type="submit">ورود به سیستم</button>
        </form>
    </div>
</body>
</html>
