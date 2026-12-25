<?php
require_once __DIR__ . '/../includes/auth.php';
requireAccountant();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/jdf.php';
require_once __DIR__ . '/../includes/plate_helper.php';
require_once __DIR__ . '/../controllers/settlement_controller.php';
require_once __DIR__ . '/../controllers/visit_controller.php';

$type = $_GET['type'] ?? '';
$from = normalize_date_input($_GET['from'] ?? date('Y-m-01'));
$to   = normalize_date_input($_GET['to']   ?? date('Y-m-d'));

$titles = [
    'visits'       => 'مراجعات',
    'payments'     => 'پرداخت‌ها',
    'cars'         => 'خودروها',
    'settlements'  => 'تسویه‌های صندوق',
    'shifts'       => 'شیفت‌های کاری',
    'wallet'       => 'تراکنش‌های کیف پول',
];
$page_title = 'پیش‌نمایش: ' . ($titles[$type] ?? 'نامشخص');
require_once __DIR__ . '/../includes/header.php';

if (!isset($titles[$type])) {
    echo '<div class="alert error">نوع گزارش نامعتبر است.</div>';
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

// گرفتن داده‌ها بر اساس نوع
$rows = [];
$rawHeaders = [];
switch ($type) {
    case 'visits':
        $rows = getVisitsForExport($from, $to);
        break;
    case 'payments':
        $rows = getPaymentsForExport($from, $to);
        break;
    case 'cars':
        $rows = getCarsForExport();
        break;
    case 'settlements':
        $rows = getSettlementsForExport($from, $to);
        break;
    case 'shifts':
        $rows = getShiftsForExport($from, $to);
        break;
    case 'wallet':
        $rows = getWalletTransactionsForExport($from, $to);
        break;
}

$headers = !empty($rows) ? array_values($rows[0]) : [];
$dataRows = array_slice($rows, 1);
$totalRows = count($dataRows);

$fromJalali = jdate('Y/m/d', strtotime($from));
$toJalali = jdate('Y/m/d', strtotime($to));
?>

<div class="page-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:1rem;">
    <h2><i class="fas fa-table"></i> پیش‌نمایش <?= htmlspecialchars($titles[$type]) ?></h2>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <a href="export.php" class="btn"><i class="fas fa-arrow-right"></i> بازگشت</a>
        <form method="post" action="export_download.php" style="display:inline;">
            <input type="hidden" name="type" value="<?= htmlspecialchars($type) ?>">
            <input type="hidden" name="from" value="<?= htmlspecialchars($from) ?>">
            <input type="hidden" name="to" value="<?= htmlspecialchars($to) ?>">
            <button type="submit" class="btn-success"><i class="fas fa-download"></i> دانلود اکسل</button>
        </form>
    </div>
</div>

<div class="box" style="background:var(--info-light);border:1px solid #a5f3fc;margin-bottom:1rem;">
    <div style="display:flex;gap:2rem;flex-wrap:wrap;font-size:0.85rem;color:var(--gray-700);">
        <span><strong>نوع گزارش:</strong> <?= htmlspecialchars($titles[$type]) ?></span>
        <?php if ($type !== 'cars'): ?>
        <span><strong>بازه:</strong> <?= htmlspecialchars($fromJalali) ?> تا <?= htmlspecialchars($toJalali) ?></span>
        <?php endif; ?>
        <span><strong>تعداد رکوردها:</strong> <?= number_format($totalRows) ?></span>
    </div>
</div>

<?php if (empty($dataRows)): ?>
    <div class="box" style="text-align:center;padding:3rem;">
        <div style="font-size:3rem;color:var(--gray-300);margin-bottom:1rem;"><i class="fas fa-inbox"></i></div>
        <p style="color:var(--gray-500);font-size:1.1rem;">داده‌ای برای نمایش وجود ندارد.</p>
    </div>
<?php else: ?>
    <div class="box">
        <div class="table-wrapper" style="overflow-x:auto;">
            <table style="font-size:0.8rem;">
                <thead>
                    <tr>
                        <?php foreach ($headers as $h): ?>
                            <th><?= htmlspecialchars($h) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($dataRows as $row): ?>
                        <tr>
                            <?php foreach ($row as $cell): ?>
                                <td>
                                    <?php
                                    if (is_numeric($cell) && (int)$cell >= 1000) {
                                        echo number_format((int)$cell);
                                    } elseif (is_numeric($cell)) {
                                        echo htmlspecialchars((string)$cell);
                                    } else {
                                        echo htmlspecialchars((string)$cell ?: '—');
                                    }
                                    ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($totalRows > 100): ?>
            <p style="text-align:center;color:var(--gray-400);margin-top:1rem;font-size:0.85rem;">
                <i class="fas fa-info-circle"></i> نمایش ۱۰۰ ردیف اول از <?= number_format($totalRows) ?> رکورد. برای مشاهده همه، فایل اکسل را دانلود کنید.
            </p>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
