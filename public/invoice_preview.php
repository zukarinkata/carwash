<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/jdf.php';
require_once __DIR__ . '/../includes/plate_helper.php';
require_once __DIR__ . '/../controllers/visit_controller.php';
require_once __DIR__ . '/../controllers/settlement_controller.php';

$visit_id = (int)($_GET['visit_id'] ?? 0);
$visit = $visit_id ? getVisitById($visit_id) : null;

if (!$visit) {
    header('Location: ' . BASE_URL . '/queue.php');
    exit;
}

$servicesStmt = $pdo->prepare('SELECT s.service_name, vs.final_price FROM visit_services vs JOIN services s ON vs.service_id = s.service_id WHERE vs.visit_id = ?');
$servicesStmt->execute([$visit_id]);
$visitServices = $servicesStmt->fetchAll();

$shopName = getSetting('shop_name', 'کارواش ما');
$shopPhone = getSetting('shop_phone', '');
$shopAddress = getSetting('shop_address', '');

$paymentMethodLabels = ['cash' => 'نقد', 'POS' => 'کارتخوان', 'wallet' => 'کیف پول', 'C2C' => 'کارت به کارت'];
$paymentsStmt = $pdo->prepare('SELECT * FROM visit_payments WHERE visit_id = ? ORDER BY payment_id');
$paymentsStmt->execute([$visit_id]);
$paymentList = $paymentsStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>پیش‌نمایش فاکتور — مراجعه #<?= $visit_id ?></title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
    <style>
        @page { size: auto; margin: 4mm; }
        @media print {
            body { background: #fff !important; padding: 0 !important; margin: 0 !important; }
            .no-print { display: none !important; }
            .preview-container { box-shadow: none !important; border: none !important; max-width: 140mm !important; margin: 0 auto !important; }
        }
        body {
            background: var(--gray-200);
            display: flex;
            flex-direction: column;
            align-items: center;
            min-height: 100vh;
            padding: 1.5rem 1rem;
        }
        .preview-header {
            width: 100%;
            max-width: 420px;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .preview-header h2 {
            font-size: 1rem;
            color: var(--gray-700);
        }
        .preview-actions {
            display: flex;
            gap: 0.5rem;
        }
        .preview-container {
            background: #fff;
            width: 100%;
            max-width: 420px;
            border-radius: var(--radius-xl);
            overflow: hidden;
            box-shadow: var(--shadow-lg);
        }
        .invoice {
            padding: 1.5rem;
            font-size: 14px;
            line-height: 1.8;
            /* رنگ‌های ثابت روشن — مستقل از متغیرهای قالب تیره */
            color: #1e293b;
        }
        .invoice-header {
            text-align: center;
            border-bottom: 3px double #94a3b8;
            padding-bottom: 12px;
            margin-bottom: 12px;
        }
        .invoice-header .shop-icon { font-size: 2.5rem; color: #0f172a; }
        .invoice-header h1 {
            font-size: 1.3rem;
            font-weight: 800;
            margin: 4px 0;
            color: #0f172a;
        }
        .invoice-header .shop-info {
            font-size: 0.78rem;
            color: #475569;
            font-weight: 600;
        }
        .invoice-header .invoice-title {
            font-size: 0.8rem;
            color: #64748b;
            margin-top: 4px;
        }
        .inv-section {
            margin-bottom: 12px;
        }
        .inv-section-title {
            font-size: 0.8rem;
            font-weight: 800;
            color: #334155;
            margin-bottom: 6px;
            padding-bottom: 4px;
            border-bottom: 1px dashed #cbd5e1;
        }
        .inv-row {
            display: flex;
            justify-content: space-between;
            padding: 3px 0;
            font-size: 0.85rem;
        }
        .inv-row .label { color: #64748b; font-weight: 600; }
        .inv-row .value { font-weight: 700; color: #0f172a; }
        .inv-services {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 10px 12px;
            margin-bottom: 12px;
        }
        .inv-service-item {
            display: flex;
            justify-content: space-between;
            padding: 3px 0;
            font-size: 0.82rem;
        }
        .inv-service-item .srv-name { color: #1e293b; font-weight: 600; }
        .inv-service-item .srv-price { font-weight: 800; color: #0f172a; }
        .inv-total {
            text-align: center;
            background: linear-gradient(135deg, var(--primary) 0%, #1d4ed8 100%);
            color: #fff;
            padding: 12px;
            border-radius: 10px;
            margin-bottom: 12px;
        }
        .inv-total .total-label {
            font-size: 0.75rem;
            opacity: 0.8;
        }
        .inv-total .total-amount {
            font-size: 1.5rem;
            font-weight: 800;
            direction: ltr;
        }
        .inv-total .total-unit {
            font-size: 0.7rem;
            opacity: 0.8;
        }
        .inv-payments {
            margin-bottom: 12px;
        }
        .inv-pay-item {
            display: flex;
            justify-content: space-between;
            padding: 4px 8px;
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
            color: #1e293b;
            border-radius: 6px;
            margin-bottom: 4px;
            font-size: 0.8rem;
        }
        .inv-footer {
            text-align: center;
            border-top: 1px dashed #cbd5e1;
            padding-top: 10px;
            font-size: 0.75rem;
            color: #64748b;
            font-weight: 600;
        }
        .inv-footer p { margin: 2px 0; }
        .inv-status-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 700;
        }
        .inv-status-badge.waiting { background: #fef3c7; color: #92400e; }
        .inv-status-badge.in_progress { background: #dbeafe; color: #1e40af; }
        .inv-status-badge.ready { background: #d1fae5; color: #065f46; }
    </style>
</head>
<body>

<div class="preview-header no-print">
    <h2><i class="fas fa-receipt"></i> پیش‌نمایش فاکتور</h2>
    <div class="preview-actions">
        <a href="<?= BASE_URL ?>/queue.php" class="btn btn-secondary btn-sm">بازگشت به صف</a>
        <button onclick="window.print()" class="btn btn-success btn-sm"><i class="fas fa-print"></i> چاپ</button>
    </div>
</div>

<div class="preview-container">
    <div class="invoice">
        <!-- هدر فاکتور -->
        <div class="invoice-header">
            <div class="shop-icon"><i class="fas fa-car"></i></div>
            <h1><?= htmlspecialchars($shopName) ?></h1>
            <?php if ($shopPhone || $shopAddress): ?>
                <div class="shop-info">
                    <?php if ($shopPhone): ?><i class="fas fa-phone"></i> <?= htmlspecialchars($shopPhone) ?><?php endif; ?>
                    <?php if ($shopPhone && $shopAddress): ?> | <?php endif; ?>
                    <?php if ($shopAddress): ?><?= htmlspecialchars($shopAddress) ?><?php endif; ?>
                </div>
            <?php endif; ?>
            <div class="invoice-title">فاکتور سرویس خودرو</div>
        </div>

        <!-- اطلاعات مراجعه -->
        <div class="inv-section">
            <div class="inv-section-title">اطلاعات مراجعه</div>
            <div class="inv-row">
                <span class="label">شماره مراجعه</span>
                <span class="value">#<?= $visit_id ?></span>
            </div>
            <div class="inv-row">
                <span class="label">تاریخ ورود</span>
                <span class="value"><?= jdate('Y/m/d', strtotime($visit['visit_date'])) ?></span>
            </div>
            <div class="inv-row">
                <span class="label">ساعت ورود</span>
                <span class="value"><?= jdate('H:i', strtotime($visit['visit_date'])) ?></span>
            </div>
            <div class="inv-row">
                <span class="label">وضعیت</span>
                <span class="value">
                    <?php
                    $statusText = ['waiting' => 'در انتظار', 'in_progress' => 'در حال انجام', 'ready' => 'آماده تحویل', 'delivered' => 'تحویل شده', 'canceled' => 'لغو شده'];
                    echo $statusText[$visit['status']] ?? $visit['status'];
                    ?>
                </span>
            </div>
        </div>

        <!-- اطلاعات خودرو -->
        <div class="inv-section">
            <div class="inv-section-title">اطلاعات خودرو</div>
            <div class="inv-row">
                <span class="label">پلاک</span>
                <span class="value"><?= plateHtml($visit['plate_number'], 'lg') ?></span>
            </div>
            <div class="inv-row">
                <span class="label">مدل</span>
                <span class="value"><?= htmlspecialchars($visit['model'] ?: '—') ?></span>
            </div>
            <?php if ($visit['color']): ?>
            <div class="inv-row">
                <span class="label">رنگ</span>
                <span class="value"><?= htmlspecialchars($visit['color']) ?></span>
            </div>
            <?php endif; ?>
            <?php if ($visit['owner_name']): ?>
            <div class="inv-row">
                <span class="label">مالک</span>
                <span class="value"><?= htmlspecialchars($visit['owner_name']) ?></span>
            </div>
            <?php endif; ?>
        </div>

        <!-- سرویس‌ها -->
        <div class="inv-services">
            <div class="inv-section-title" style="border:none;margin-bottom:4px;padding:0;">خدمات انتخابی</div>
            <?php foreach ($visitServices as $srv): ?>
            <div class="inv-service-item">
                <span class="srv-name">🔹 <?= htmlspecialchars($srv['service_name']) ?></span>
                <span class="srv-price"><?= $srv['final_price'] > 0 ? number_format($srv['final_price']) . ' تومان' : '<em style="color:#dc2626;font-style:normal;font-weight:700;">قیمت: پس از انجام</em>' ?></span>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- جمع کل -->
        <div class="inv-total">
            <div class="total-label">مبلغ قابل پرداخت</div>
            <div class="total-amount"><?= number_format($visit['total_cost']) ?></div>
            <div class="total-unit">تومان</div>
        </div>

        <!-- پرداخت‌ها -->
        <?php if (!empty($paymentList)): ?>
        <div class="inv-payments">
            <div class="inv-section-title">پرداخت‌های انجام شده</div>
            <?php foreach ($paymentList as $p): ?>
            <div class="inv-pay-item">
                <span><?= $paymentMethodLabels[$p['payment_method']] ?? $p['payment_method'] ?></span>
                <span style="font-weight:700;"><?= number_format($p['amount']) ?> تومان</span>
            </div>
            <?php endforeach; ?>
            <div class="inv-row" style="margin-top:6px;padding:6px 8px;background:#fff7ed;border:1px solid #fed7aa;border-radius:6px;">
                <span class="label" style="color:#c2410c;font-weight:600;">مانده حساب</span>
                <span class="value" style="color:#9a3412;font-weight:800;"><?= number_format($visit['total_cost'] - array_sum(array_column($paymentList, 'amount'))) ?> تومان</span>
            </div>
        </div>
        <?php endif; ?>

        <!-- فوتر -->
        <div class="inv-footer">
            <p>از اعتماد شما متشکریم 🙏</p>
            <?php if ($shopPhone): ?>
            <p>تلفن: <?= htmlspecialchars($shopPhone) ?></p>
            <?php endif; ?>
            <p style="margin-top:6px;color:#64748b;">نسخه مشتری</p>
        </div>
    </div>
</div>

<div style="margin-top:1rem;width:100%;max-width:420px;" class="no-print">
    <div style="display:flex;gap:0.5rem;">
        <a href="<?= BASE_URL ?>/queue.php" class="btn btn-secondary" style="flex:1;justify-content:center;"><i class="fas fa-clipboard-list"></i> بازگشت به صف</a>
        <a href="<?= BASE_URL ?>/print_receipt.php?visit_id=<?= $visit_id ?>" target="_blank" class="btn btn-outline" style="flex:1;justify-content:center;"><i class="fas fa-print"></i> چاپ پیشرفته</a>
    </div>
</div>

</body>
</html>
