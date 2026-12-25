<?php
require_once __DIR__ . '/../includes/auth.php';
requireAccountant();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/jdf.php';
require_once __DIR__ . '/../includes/plate_helper.php';
require_once __DIR__ . '/../controllers/settlement_controller.php';
require_once dirname(__DIR__) . '/lib/SimpleXLSXGen.php';

use Shuchkin\SimpleXLSXGen;

/**
 * تبدیل شماره ستون (1-based) به حرف اکسل: 1=>A, 10=>J, 27=>AA
 */
function exportColLetter(int $n): string {
    $letters = '';
    while ($n > 0) {
        $n--;
        $letters = chr(65 + ($n % 26)) . $letters;
        $n = intdiv($n, 26);
    }
    return $letters;
}

/**
 * سطر عنوان سربرگ اکسل: عنوان بزرگ، بولد، وسط‌چین با پس‌زمینه رنگی.
 */
function exportTitleCell(string $title, string $bg): string {
    return '<b><center><middle><style color="#FFFFFF" bgcolor="' . $bg . '" font-size="14" height="26">'
        . $title . '</style></middle></center></b>';
}

/**
 * سطر بازه تاریخی (زیر عنوان). اگر بازه‌ای وجود نداشت، null پاس داده شود.
 */
function exportRangeCell(?string $rangeText): ?string {
    if ($rangeText === null || $rangeText === '') return null;
    return '<b><center><style color="#1e40af" bgcolor="#dbeafe" font-size="11" height="18">'
        . $rangeText . '</style></center></b>';
}

/**
 * سطر اطلاعات متا: نام فروشگاه و تاریخ تولید گزارش.
 */
function exportMetaCell(string $shopName, string $generatedAt): string {
    return '<center><style color="#64748b" font-size="10">'
        . $shopName . ' | تاریخ تولید گزارش: ' . $generatedAt . '</style></center>';
}

/**
 * بلوک سربرگ کامل (سطرهای خالی + عنوان + بازه + متا).
 *
 * @return array[]
 */
function exportHeaderBlock(string $title, string $bg, int $colCount, ?string $rangeText, string $shopName, string $generatedAt): array {
    $rows = [array_fill(0, $colCount, '')];
    $rows[] = [exportTitleCell($title, $bg)];
    $rows[] = [exportRangeCell($rangeText) ?? exportMetaCell($shopName, $generatedAt)];
    if ($rangeText !== null && $rangeText !== '') {
        $rows[] = [exportMetaCell($shopName, $generatedAt)];
    }
    $rows[] = array_fill(0, $colCount, '');
    return $rows;
}

/**
 * استایل‌دهی سطر نام ستون‌ها: بولد، وسط‌چین، زمینه تیره.
 */
function exportStyledHeaderRow(array $headers): array {
    return array_map(function ($h) {
        return '<b><center><style color="#FFFFFF" bgcolor="#334155">' . $h . '</style></center></b>';
    }, $headers);
}

$type = $_POST['type'] ?? '';
$from = normalize_date_input($_POST['from'] ?? date('Y-m-01'));
$to   = normalize_date_input($_POST['to']   ?? date('Y-m-d'));

$shopName    = getSetting('shop_name', 'کارواش');
$fromJalali  = jdate('Y/m/d', strtotime($from));
$toJalali    = jdate('Y/m/d', strtotime($to));
$generatedAt = jdate('Y/m/d H:i');
$rangeText   = 'بازه زمانی: از ' . $fromJalali . ' تا ' . $toJalali;

$configs = [
    'visits' => [
        'title' => 'لیست مراجعات',
        'bg'    => '#1e40af',
        'sheet' => 'مراجعات',
        'range' => true,
        'rows'  => fn () => getVisitsForExport($from, $to),
    ],
    'payments' => [
        'title' => 'لیست پرداخت‌های مشتریان',
        'bg'    => '#166534',
        'sheet' => 'پرداخت‌ها',
        'range' => true,
        'rows'  => fn () => getPaymentsForExport($from, $to),
    ],
    'cars' => [
        'title' => 'لیست خودروهای ثبت‌شده',
        'bg'    => '#7c3aed',
        'sheet' => 'خودروها',
        'range' => false, // بدون فیلتر تاریخی
        'rows'  => fn () => getCarsForExport(),
    ],
    'settlements' => [
        'title' => 'گزارش تسویه‌های صندوق',
        'bg'    => '#d97706',
        'sheet' => 'تسویه‌ها',
        'range' => true,
        'rows'  => fn () => getSettlementsForExport($from, $to),
    ],
    'shifts' => [
        'title' => 'گزارش شیفت‌های کاری',
        'bg'    => '#0f766e',
        'sheet' => 'شیفت‌ها',
        'range' => true,
        'rows'  => fn () => getShiftsForExport($from, $to),
    ],
    'wallet' => [
        'title' => 'تراکنش‌های کیف پول مشتریان',
        'bg'    => '#16a34a',
        'sheet' => 'تراکنش‌های کیف پول',
        'range' => true,
        'rows'  => fn () => getWalletTransactionsForExport($from, $to),
    ],
];

if (!isset($configs[$type])) {
    die('نوع خروجی نامعتبر.');
}
$cfg  = $configs[$type];
$rows = $cfg['rows']();
$colCount = max(1, count($rows[0] ?? []));

// فوتر جمع کل برای پرداخت‌ها
if ($type === 'payments' && count($rows) > 1) {
    $totalCount  = count($rows) - 1;
    $totalAmount = 0;
    for ($i = 1; $i < count($rows); $i++) {
        $totalAmount += (int)($rows[$i][2] ?? 0);
    }
    $rows[] = array_fill(0, $colCount, '');
    $rows[] = ['<b><center><style color="#FFFFFF" bgcolor="#166534" font-size="12" height="22">'
        . 'جمع کل: ' . number_format($totalCount) . ' پرداخت — مبلغ کل: ' . number_format($totalAmount) . ' تومان'
        . '</style></center></b>'];
}

// سربرگ (عنوان + بازه + متا)
$headerRows = exportHeaderBlock($cfg['title'], $cfg['bg'], $colCount, $cfg['range'] ? $rangeText : null, $shopName, $generatedAt);
$preCount   = count($headerRows); // تعداد سطرهای بالای سطر نام ستون‌ها

// استایل سطر نام ستون‌ها
if (!empty($rows)) {
    $rows[0] = exportStyledHeaderRow($rows[0]);
}

$rows = array_merge($headerRows, $rows);

$xlsx = new SimpleXLSXGen();
$xlsx->setAuthor('سیستم ' . $shopName);
$xlsx->setCompany($shopName);
$xlsx->rightToLeft();
$xlsx->addSheet($rows, $cfg['sheet']);

// ادغام سلول‌های سربرگ برای نمای زیبا
$lastCol = exportColLetter($colCount);
$xlsx->mergeCells('A2:' . $lastCol . '2');                       // عنوان
if ($cfg['range']) {
    $xlsx->mergeCells('A3:' . $lastCol . '3');                   // بازه تاریخی
}
$metaRow = $cfg['range'] ? 4 : 3;
$xlsx->mergeCells('A' . $metaRow . ':' . $lastCol . $metaRow);   // نام فروشگاه / تاریخ تولید

// ثابت نگه‌داشتن سربرگ هنگام اسکرول
$xlsx->freezePanes('A' . ($preCount + 2));

$xlsx->downloadAs("carwash_{$type}_{$from}_{$to}.xlsx");
exit;
