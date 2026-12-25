<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAdmin();
require_once __DIR__ . '/../../controllers/audit_controller.php';
require_once __DIR__ . '/../../includes/jdf.php';

$page_title = 'لاگ ممیزی';
require_once __DIR__ . '/../../includes/header.php';

$from = $_GET['from'] ?? date('Y-m-d', strtotime('-7 days'));
$to = $_GET['to'] ?? date('Y-m-d');
$from = normalize_date_input($from);
$to   = normalize_date_input($to);
$entity_type = $_GET['entity_type'] ?? '';
$limit = min((int)($_GET['limit'] ?? 100), 500);

$logs = getAuditLog($from, $to, $entity_type ?: null, $limit);
$entityTypes = getAuditEntityTypes();

$actionLabels = [
    'create' => ['ایجاد', '#16a34a'],
    'delete' => ['حذف', '#dc2626'],
    'login' => ['ورود', '#3b82f6'],
    'logout' => ['خروج', '#64748b'],
    'open_shift' => ['باز کردن شیفت', '#f59e0b'],
    'close_shift' => ['بستن شیفت', '#8b5cf6'],
    'payment' => ['پرداخت', '#22c55e'],
    'status_change' => ['تغییر وضعیت', '#06b6d4'],
];
?>

<div class="page-header">
    <h2><i class="fas fa-clipboard-list"></i> لاگ ممیزی</h2>
</div>

<div class="box">
    <form method="get" class="form-inline">
        <label>از:</label>
        <input type="date" name="from" value="<?= htmlspecialchars($from) ?>">
        <label>تا:</label>
        <input type="date" name="to" value="<?= htmlspecialchars($to) ?>">
        <label>نوع:
            <select name="entity_type">
                <option value="">همه</option>
                <?php foreach ($entityTypes as $et): ?>
                    <option value="<?= htmlspecialchars($et) ?>" <?= $entity_type === $et ? 'selected' : '' ?>><?= htmlspecialchars($et) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>تعداد:
            <select name="limit">
                <option value="50" <?= $limit === 50 ? 'selected' : '' ?>>50</option>
                <option value="100" <?= $limit === 100 ? 'selected' : '' ?>>100</option>
                <option value="250" <?= $limit === 250 ? 'selected' : '' ?>>250</option>
                <option value="500" <?= $limit === 500 ? 'selected' : '' ?>>500</option>
            </select>
        </label>
        <button type="submit" class="btn-primary">فیلتر</button>
    </form>
</div>

<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th>زمان</th>
                <th>کاربر</th>
                <th>عملیات</th>
                <th>نوع</th>
                <th>شناسه</th>
                <th>جزئیات</th>
                <th>IP</th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($logs)): ?>
            <tr><td colspan="7" style="text-align:center;color:#94a3b8;padding:2rem;">لاگی یافت نشد</td></tr>
        <?php else: ?>
            <?php foreach ($logs as $log): ?>
                <?php
                $actionInfo = $actionLabels[$log['action']] ?? [$log['action'], '#64748b'];
                [$actionLabel, $actionColor] = $actionInfo;
                ?>
                <tr>
                    <td style="font-size:0.8rem;white-space:nowrap;"><?= jdate('Y/m/d H:i:s', strtotime($log['created_at'])) ?></td>
                    <td><?= htmlspecialchars($log['username'] ?? '—') ?></td>
                    <td><span style="background:<?= $actionColor ?>22;color:<?= $actionColor ?>;padding:2px 8px;border-radius:12px;font-size:0.75rem;font-weight:600;"><?= $actionLabel ?></span></td>
                    <td><?= htmlspecialchars($log['entity_type']) ?></td>
                    <td><?= $log['entity_id'] ?? '—' ?></td>
                    <td style="font-size:0.75rem;max-width:300px;overflow:hidden;text-overflow:ellipsis;">
                        <?php if ($log['old_value']): ?><div style="color:#dc2626;">قدیم: <?= htmlspecialchars(mb_substr($log['old_value'], 0, 80)) ?></div><?php endif; ?>
                        <?php if ($log['new_value']): ?><div style="color:#16a34a;">جدید: <?= htmlspecialchars(mb_substr($log['new_value'], 0, 80)) ?></div><?php endif; ?>
                    </td>
                    <td style="font-size:0.75rem;color:#94a3b8;direction:ltr;"><?= htmlspecialchars($log['ip_address'] ?? '—') ?></td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
