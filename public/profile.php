<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/db.php';

/**
 * تغییر اندازه و فشرده‌سازی تصویر آواتار و ذخیره به‌صورت JPEG مربعی
 * - برش از مرکز (crop) برای تولید آواتار مربعی بدون اعوجاج
 * - حداکثر ابعاد ۲۵۶×۲۵۶ پیکسل
 * - تبدیل همه فرمت‌ها به JPEG فشرده
 */
function resizeAndSaveAvatar(string $srcPath, string $destPath, string $mime, int $maxSize = 256, int $quality = 85): bool {
    if (!function_exists('imagecreatetruecolor')) return false;

    // بارگذاری تصویر مبدأ بر اساس نوع
    $src = null;
    switch ($mime) {
        case 'image/jpeg': $src = @imagecreatefromjpeg($srcPath); break;
        case 'image/png':  $src = @imagecreatefrompng($srcPath);  break;
        case 'image/webp': $src = @imagecreatefromwebp($srcPath); break;
        case 'image/gif':  $src = @imagecreatefromgif($srcPath);  break;
        default: return false;
    }
    if (!$src) return false;

    $srcW = imagesx($src);
    $srcH = imagesy($src);
    if ($srcW <= 0 || $srcH <= 0) return false;

    // محاسبه برش از مرکز (مربعی کردن)
    $minDim = min($srcW, $srcH);
    $cropX = (int)(($srcW - $minDim) / 2);
    $cropY = (int)(($srcH - $minDim) / 2);

    // اندازه نهایی
    $outSize = min($minDim, $maxSize);

    // ساخت بوم خروجی
    $dst = imagecreatetruecolor($outSize, $outSize);
    if (!$dst) return false;

    // برش از مرکز و تغییر اندازه
    imagecopyresampled($dst, $src, 0, 0, $cropX, $cropY, $outSize, $outSize, $minDim, $minDim);

    // ذخیره به‌صورت JPEG فشرده
    return imagejpeg($dst, $destPath, $quality);
}

$page_title = 'پروفایل کاربر';
require_once __DIR__ . '/../includes/header.php';

$user_id = (int)($_SESSION['user_id']);
$message = '';
$error = '';

// دریافت اطلاعات کاربر
$stmt = $pdo->prepare('SELECT * FROM users WHERE user_id = ?');
$stmt->execute([$user_id]);
$user = $stmt->fetch();

if (!$user) {
    echo '<div class="alert error">کاربر یافت نشد.</div>';
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

// مسیر آواتار پیش‌فرض
$avatarUrl = null;
if (!empty($user['avatar'])) {
    $avatarUrl = BASE_URL . '/uploads/avatars/' . $user['avatar'];

    // فشرده‌سازی خودکار عکس‌های قدیمی (اگر حجمشان بزرگ است)
    $avatarPath = __DIR__ . '/uploads/avatars/' . $user['avatar'];
    if (file_exists($avatarPath) && filesize($avatarPath) > 100 * 1024) { // بزرگ‌تر از ۱۰۰ کیلوبایت
        $oldMime = mime_content_type($avatarPath);
        $compressedName = 'user_' . $user_id . '_' . time() . '.jpg';
        $compressedPath = __DIR__ . '/uploads/avatars/' . $compressedName;
        if (resizeAndSaveAvatar($avatarPath, $compressedPath, $oldMime, 256, 85)) {
            unlink($avatarPath); // حذف فایل بزرگ قدیمی
            $stmt = $pdo->prepare('UPDATE users SET avatar = ? WHERE user_id = ?');
            $stmt->execute([$compressedName, $user_id]);
            $user['avatar'] = $compressedName;
            $avatarUrl = BASE_URL . '/uploads/avatars/' . $compressedName;
        }
    }
}

// پردازش آپلود عکس
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'upload_avatar') {
        if (!isset($_FILES['avatar']) || $_FILES['avatar']['error'] === UPLOAD_ERR_NO_FILE) {
            $error = 'فایلی انتخاب نشده است.';
        } elseif ($_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
            $error = 'خطا در آپلود فایل. کد: ' . $_FILES['avatar']['error'];
        } else {
            $file = $_FILES['avatar'];
            $allowedTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
            $maxSize = 2 * 1024 * 1024; // ۲ مگابایت

            if (!in_array($file['type'], $allowedTypes, true)) {
                $error = 'فرمت فایل مجاز نیست. فقط JPG، PNG، WEBP، GIF.';
            } elseif ($file['size'] > $maxSize) {
                $error = 'حجم فایل باید کمتر از ۲ مگابایت باشد.';
            } else {
                // بررسی واقعی نوع فایل
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $realMime = finfo_file($finfo, $file['tmp_name']);
                if (!in_array($realMime, $allowedTypes, true)) {
                    $error = 'فایل انتخاب شده تصویر معتبری نیست.';
                } elseif (!function_exists('imagecreatetruecolor')) {
                    $error = 'افزونه GD در PHP فعال نیست. با مدیر سرور تماس بگیرید.';
                } else {
                    // نام فایل یکتا — همیشه به صورت jpg ذخیره می‌شود (فشرده‌تر)
                    $newName = 'user_' . $user_id . '_' . time() . '.jpg';
                    $uploadDir = __DIR__ . '/uploads/avatars/';
                    $targetPath = $uploadDir . $newName;

                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0775, true);
                    }

                    // فشرده‌سازی و تغییر اندازه عکس با GD
                    $maxDim = 256; // حداکثر ابعاد ۲۵۶ پیکسل (مربع)
                    $quality = 85; // کیفیت JPEG

                    if (resizeAndSaveAvatar($file['tmp_name'], $targetPath, $realMime, $maxDim, $quality)) {
                        // حذف آواتار قدیمی
                        if (!empty($user['avatar']) && file_exists($uploadDir . $user['avatar'])) {
                            unlink($uploadDir . $user['avatar']);
                        }
                        // ذخیره در دیتابیس
                        $stmt = $pdo->prepare('UPDATE users SET avatar = ? WHERE user_id = ?');
                        $stmt->execute([$newName, $user_id]);
                        $message = 'عکس پروفایل با موفقیت تغییر کرد.';
                        $user['avatar'] = $newName;
                        $avatarUrl = BASE_URL . '/uploads/avatars/' . $newName;
                    } else {
                        // fallback: اگر GD کار نکرد، حداقل فایل اصلی را ذخیره کن
                        if (move_uploaded_file($file['tmp_name'], $targetPath)) {
                            if (!empty($user['avatar']) && file_exists($uploadDir . $user['avatar'])) {
                                unlink($uploadDir . $user['avatar']);
                            }
                            $stmt = $pdo->prepare('UPDATE users SET avatar = ? WHERE user_id = ?');
                            $stmt->execute([$newName, $user_id]);
                            $message = 'عکس پروفایل تغییر کرد (فشرده‌سازی انجام نشد — GD غیرفعال است).';
                            $user['avatar'] = $newName;
                            $avatarUrl = BASE_URL . '/uploads/avatars/' . $newName;
                        } else {
                            $error = 'خطا در ذخیره فایل. پوشه uploads/avatars باید قابل‌نوشتن باشد.';
                        }
                    }
                }
            }
        }
    } elseif ($action === 'remove_avatar') {
        if (!empty($user['avatar'])) {
            $uploadDir = __DIR__ . '/uploads/avatars/';
            if (file_exists($uploadDir . $user['avatar'])) {
                unlink($uploadDir . $user['avatar']);
            }
            $stmt = $pdo->prepare('UPDATE users SET avatar = NULL WHERE user_id = ?');
            $stmt->execute([$user_id]);
            $message = 'عکس پروفایل حذف شد.';
            $user['avatar'] = null;
            $avatarUrl = null;
        }
    } elseif ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (empty($current) || empty($new) || empty($confirm)) {
            $error = 'تمام فیلدها الزامی هستند.';
        } elseif (!password_verify($current, $user['password_hash'])) {
            $error = 'رمز عبور فعلی اشتباه است.';
        } elseif (strlen($new) < 4) {
            $error = 'رمز عبور جدید باید حداقل ۴ کاراکتر باشد.';
        } elseif ($new !== $confirm) {
            $error = 'تکرار رمز عبور با رمز جدید مطابقت ندارد.';
        } else {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare('UPDATE users SET password_hash = ? WHERE user_id = ?');
            $stmt->execute([$hash, $user_id]);
            $message = 'رمز عبور با موفقیت تغییر کرد.';
            $user['password_hash'] = $hash;
        }
    }
}

$initial = mb_substr($user['username'], 0, 1, 'UTF-8');
?>

<div class="page-header">
    <h2><i class="fas fa-user-circle"></i> پروفایل کاربر</h2>
</div>

<?php if ($message): ?>
    <div class="alert success"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div style="display:grid;grid-template-columns:320px 1fr;gap:1.5rem;align-items:start;" class="profile-grid">

    <!-- کارت عکس پروفایل -->
    <div class="box" style="text-align:center;">
        <div class="avatar-preview">
            <?php if ($avatarUrl): ?>
                <img src="<?= htmlspecialchars($avatarUrl) ?>?v=<?= time() ?>" alt="avatar" class="avatar-img">
            <?php else: ?>
                <div class="avatar-placeholder"><?= htmlspecialchars($initial) ?></div>
            <?php endif; ?>
        </div>
        <h3 style="margin:1rem 0 0.25rem;"><?= htmlspecialchars($user['username']) ?></h3>
        <p style="color:var(--gray-500);font-size:0.85rem;margin-bottom:1.5rem;">
            <?php
            $roleLabels = ['admin' => 'مدیر', 'operator' => 'اپراتور', 'technician' => 'تکنسین', 'accountant' => 'حسابدار'];
            echo $roleLabels[$user['role']] ?? $user['role'];
            ?>
        </p>

        <form method="post" enctype="multipart/form-data" style="margin-bottom:0.5rem;" data-loading-text="در حال آپلود عکس">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="upload_avatar">
            <label class="avatar-upload-btn">
                <i class="fas fa-camera"></i> انتخاب عکس
                <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif" hidden onchange="this.form.requestSubmit ? this.form.requestSubmit() : this.form.submit()">
            </label>
        </form>
        <?php if ($avatarUrl): ?>
            <form method="post" class="profile-remove-avatar" data-no-loading="1">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="remove_avatar">
                <button type="submit" class="btn-danger" style="font-size:0.8rem;padding:6px 14px;">
                    <i class="fas fa-trash"></i> حذف عکس
                </button>
            </form>
        <?php endif; ?>
        <p style="color:#94a3b8;font-size:0.75rem;margin-top:1rem;">
            فرمت: JPG، PNG، WEBP، GIF<br>حداکثر حجم: ۲ مگابایت
        </p>
    </div>

    <!-- کارت اطلاعات و تغییر رمز -->
    <div>
        <div class="box" style="margin-bottom:1.5rem;">
            <h3><i class="fas fa-info-circle"></i> اطلاعات کاربری</h3>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-top:1rem;">
                <div>
                    <label style="color:#94a3b8;font-size:0.8rem;display:block;margin-bottom:4px;">نام کاربری</label>
                    <strong><?= htmlspecialchars($user['username']) ?></strong>
                </div>
                <div>
                    <label style="color:#94a3b8;font-size:0.8rem;display:block;margin-bottom:4px;">نقش</label>
                    <strong><?= $roleLabels[$user['role']] ?? $user['role'] ?></strong>
                </div>
                <div>
                    <label style="color:#94a3b8;font-size:0.8rem;display:block;margin-bottom:4px;">وضعیت</label>
                    <strong style="color:<?= $user['is_active'] ? '#16a34a' : '#dc2626' ?>;">
                        <?= $user['is_active'] ? 'فعال' : 'غیرفعال' ?>
                    </strong>
                </div>
                <div>
                    <label style="color:#94a3b8;font-size:0.8rem;display:block;margin-bottom:4px;">تاریخ عضویت</label>
                    <strong><?= htmlspecialchars($user['created_at']) ?></strong>
                </div>
            </div>
        </div>

        <div class="box">
            <h3><i class="fas fa-key"></i> تغییر رمز عبور</h3>
            <form method="post" style="margin-top:1rem;max-width:400px;" data-loading-text="در حال ذخیره رمز">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="change_password">
                <div class="form-col" style="margin-bottom:1rem;">
                    <label>رمز عبور فعلی:</label>
                    <input type="password" name="current_password" required style="width:100%;">
                </div>
                <div class="form-col" style="margin-bottom:1rem;">
                    <label>رمز عبور جدید:</label>
                    <input type="password" name="new_password" required style="width:100%;">
                </div>
                <div class="form-col" style="margin-bottom:1rem;">
                    <label>تکرار رمز عبور جدید:</label>
                    <input type="password" name="confirm_password" required style="width:100%;">
                </div>
                <button type="submit" class="btn-primary"><i class="fas fa-save"></i> ذخیره رمز جدید</button>
            </form>
        </div>
    </div>
</div>

<style>
.avatar-preview { display:flex; justify-content:center; }
.avatar-img, .avatar-placeholder {
    width: 180px;
    height: 180px;
    border-radius: 50%;
    object-fit: cover;
    border: 4px solid var(--gray-200);
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
}
.avatar-placeholder {
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 4.5rem;
    font-weight: 700;
    color: #fff;
    background: linear-gradient(135deg, #2563eb 0%, #7c3aed 100%);
}
.avatar-upload-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 18px;
    background: #2563eb;
    color: #fff;
    border-radius: 8px;
    cursor: pointer;
    font-weight: 600;
    font-size: 0.85rem;
    transition: all 0.2s;
}
.avatar-upload-btn:hover { background: #1d4ed8; }
@media (max-width: 768px) {
    .profile-grid { grid-template-columns: 1fr !important; }
}
</style>



<script>
jQueryReady(function($) {
    $('.profile-remove-avatar').on('submit', async function(event) {
            var form = this;
            if (form.dataset.confirmed === '1') return;
            event.preventDefault();
            var ok = await confirmAction({
                title: 'حذف عکس پروفایل',
                message: 'عکس فعلی از پروفایل شما حذف شود؟',
                confirmText: 'حذف عکس',
                danger: true
            });
            if (!ok) return;
            form.dataset.confirmed = '1';
            var btn = event.submitter || form.querySelector('button[type="submit"]');
            setButtonLoading(btn, true, 'در حال حذف');
            form.submit();
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
