<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAdmin();
require_once __DIR__ . '/../../includes/db.php';
$page_title = 'مدیریت قیمت‌های خدمات';
require_once __DIR__ . '/../../includes/header.php';

$services = $pdo->query('SELECT * FROM services WHERE is_active=1 ORDER BY category, service_name')->fetchAll();
$groups = $pdo->query('SELECT * FROM vehicle_type_groups WHERE is_active=1 ORDER BY sort_order')->fetchAll();
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_matrix') {
        $today = date('Y-m-d');
        $saved = 0;
        foreach ($services as $srv) {
            foreach ($groups as $grp) {
                $key = 'price_' . $srv['service_id'] . '_' . $grp['type_group'];
                if (isset($_POST[$key]) && $_POST[$key] !== '') {
                    $price = (int)$_POST[$key];
                    if ($price < 0) continue;
                    $stmt = $pdo->prepare('INSERT INTO service_pricing (service_id, type_group, price, valid_from)
                                           VALUES (?, ?, ?, ?)
                                           ON DUPLICATE KEY UPDATE price = VALUES(price)');
                    $stmt->execute([$srv['service_id'], $grp['type_group'], $price, $today]);
                    $saved++;
                }
            }
        }
        $message = "{$saved} قیمت ذخیره شد.";
    } elseif ($action === 'delete_price') {
        $price_id = (int)$_POST['price_id'];
        $pdo->prepare('DELETE FROM service_pricing WHERE price_id = ?')->execute([$price_id]);
        $message = 'قیمت حذف شد.';
    }
}

// ساخت ماتریس قیمت‌ها
// نکته: جدول service_pricing تاریخی است (UNIQUE روی service_id+type_group+valid_from)،
// پس برای هر ترکیب ممکن است چند ردیف با تاریخ‌های مختلف باشد. اینجا فقط آخرین
// قیمت معتبر هر ترکیب خوانده می‌شود.
$priceMatrix = [];
$stmt = $pdo->prepare('SELECT sp.service_id, sp.type_group, sp.price
                        FROM service_pricing sp
                        JOIN services s ON sp.service_id = s.service_id
                        WHERE (sp.valid_to IS NULL OR sp.valid_to >= CURDATE())
                        AND sp.valid_from <= CURDATE()
                        ORDER BY sp.valid_from ASC, sp.price_id ASC');
$stmt->execute();
foreach ($stmt->fetchAll() as $row) {
    // چون به‌ترتیب صعودی تاریخ خوانده می‌شود، آخرین مقدار (جدیدترین) باقی می‌ماند.
    $priceMatrix[$row['service_id']][$row['type_group']] = $row['price'];
}

// لیست فعلی قیمت‌ها برای نمایش (جدیدترین تاریخ اول)
$pricingList = $pdo->query('SELECT sp.*, s.service_name, v.title as group_title
                            FROM service_pricing sp
                            JOIN services s ON sp.service_id = s.service_id
                            JOIN vehicle_type_groups v ON sp.type_group = v.type_group
                            ORDER BY sp.valid_from DESC, v.sort_order, s.service_name')->fetchAll();
?>

<h2>مدیریت قیمت‌های خدمات</h2>

<?php if ($message): ?><div class="alert success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<!-- ماتریس قیمت‌گذاری -->
<div class="box">
    <h3><i class="fas fa-coins"></i> جدول قیمت‌گذاری (خدمات × گروه خودرو)</h3>
    <p style="color:var(--gray-500);font-size:0.85rem;">قیمت هر خدمت را برای هر گروه خودرو وارد کنید. فقط فیلدهایی که مقدار داشته باشند ذخیره می‌شوند.</p>
    <form method="post" action="<?= BASE_URL ?>/admin/pricing.php">
        <input type="hidden" name="action" value="save_matrix">
        <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;font-size:0.85rem;">
                <thead>
                    <tr style="background:var(--gray-100);">
                        <th style="padding:10px;text-align:right;border:1px solid var(--border);">خدمت</th>
                        <?php foreach ($groups as $g): ?>
                            <th style="padding:10px;text-align:center;border:1px solid var(--border);white-space:nowrap;"><?= htmlspecialchars($g['title']) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($services as $srv): ?>
                    <tr style="border-bottom:1px solid var(--border);">
                        <td style="padding:8px 10px;font-weight:600;border:1px solid var(--border);white-space:nowrap;"><?= htmlspecialchars($srv['service_name']) ?></td>
                        <?php foreach ($groups as $g): ?>
                            <?php $current = $priceMatrix[$srv['service_id']][$g['type_group']] ?? ''; ?>
                            <td style="padding:4px;border:1px solid var(--border);text-align:center;">
                                <input type="number" name="price_<?= $srv['service_id'] ?>_<?= $g['type_group'] ?>"
                                       value="<?= $current !== '' ? $current : '' ?>"
                                       placeholder="—" min="0" step="1000"
                                       style="width:90px;padding:4px;text-align:center;border:1px solid var(--border);border-radius:6px;">
                            </td>
                        <?php endforeach; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div style="margin-top:1rem;">
            <button type="submit" class="btn-primary">💾 ذخیره همه قیمت‌ها</button>
        </div>
    </form>
</div>

<!-- لیست فعلی قیمت‌ها -->
<div class="box">
    <h3><i class="fas fa-clipboard-list"></i> قیمت‌های فعلی ذخیره شده</h3>
    <?php if (empty($pricingList)): ?>
        <p style="color:#94a3b8;">هنوز قیمتی تعریف نشده است.</p>
    <?php else: ?>
    <div class="table-wrapper">
        <table>
            <thead>
                <tr><th>خدمت</th><th>گروه خودرو</th><th>قیمت (تومان)</th><th>از تاریخ</th><th>تا تاریخ</th><th>عملیات</th></tr>
            </thead>
            <tbody>
            <?php foreach ($pricingList as $p): ?>
            <tr>
                <td><?= htmlspecialchars($p['service_name']) ?></td>
                <td><?= htmlspecialchars($p['group_title']) ?></td>
                <td style="font-weight:700;"><?= number_format($p['price']) ?></td>
                <td><?= $p['valid_from'] ?></td>
                <td><?= $p['valid_to'] ?? 'نامحدود' ?></td>
                <td>
                    <form method="post" action="<?= BASE_URL ?>/admin/pricing.php" style="display:inline;" onsubmit="return confirm('حذف این قیمت؟')">
                        <input type="hidden" name="action" value="delete_price">
                        <input type="hidden" name="price_id" value="<?= $p['price_id'] ?>">
                        <button type="submit" class="btn-sm btn-danger"><i class="fas fa-trash"></i></button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
