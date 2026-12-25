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
    echo '<div class="alert error">مراجعه یافت نشد.</div>';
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
    <title>فاکتور مراجعه #<?= $visit_id ?></title>
    <style id="page-style">
        @page { size: auto; margin: 4mm; }
    </style>
    <style>
        @media print {
            body { margin: 0; padding: 0 !important; background: #fff !important; }
            .no-print { display: none !important; }
            .receipt {
                width: 100% !important;
                max-width: 140mm !important;
                margin: 0 auto !important;
                padding: 4mm 3mm !important;
                border: 1.5px solid #333 !important;
                border-radius: 4px !important;
                box-shadow: none !important;
            }
            .receipt-body {
                border: 1px dashed #999 !important;
                border-radius: 3px !important;
                padding: 3mm 2.5mm !important;
            }
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Tahoma', sans-serif;
            direction: rtl;
            background: #f5f5f5;
            padding: 20px;
        }
        .receipt {
            background: #fff;
            width: 320px;
            margin: 0 auto;
            padding: 20px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 13px;
            line-height: 1.8;
        }
        .receipt-body {
            border: 1px dashed #bbb;
            border-radius: 6px;
            padding: 12px;
        }
        .receipt-header {
            text-align: center;
            border-bottom: 2px dashed #333;
            padding-bottom: 10px;
            margin-bottom: 10px;
        }
        .receipt-header h2 {
            font-size: 18px;
            margin-bottom: 5px;
        }
        .receipt-header .shop-info {
            font-size: 11px;
            color: #666;
        }
        .receipt-row {
            display: flex;
            justify-content: space-between;
            padding: 3px 0;
        }
        .receipt-row .label {
            color: #666;
        }
        .receipt-row .value {
            font-weight: 700;
        }
        .receipt-services {
            border-top: 1px dashed #ccc;
            border-bottom: 1px dashed #ccc;
            margin: 10px 0;
            padding: 8px 0;
        }
        .receipt-service-item {
            display: flex;
            justify-content: space-between;
            padding: 2px 0;
            font-size: 12px;
        }
        .receipt-total {
            text-align: center;
            font-size: 16px;
            font-weight: 800;
            margin: 10px 0;
            padding: 8px;
            background: #f8f9fa;
            border-radius: 6px;
        }
        .receipt-footer {
            text-align: center;
            font-size: 10px;
            color: #999;
            margin-top: 15px;
            border-top: 1px dashed #ccc;
            padding-top: 10px;
        }
        .receipt-payments {
            margin: 8px 0;
            font-size: 11px;
        }
        .receipt-payments .pay-item {
            display: flex;
            justify-content: space-between;
            padding: 2px 0;
        }
        .print-bar {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 8px;
            margin: 20px auto;
            max-width: 420px;
        }
        .btn-print {
            display: block;
            width: 240px;
            padding: 12px;
            background: #2563eb;
            color: #fff;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            cursor: pointer;
        }
        .btn-print:hover { background: #1d4ed8; }
        .print-hint {
            font-size: 11px;
            color: #888;
            text-align: center;
            line-height: 1.7;
        }
        .back-link {
            text-align: center;
            margin-top: 10px;
        }
        .back-link a {
            color: #2563eb;
            text-decoration: none;
        }
    </style>
</head>
<body>
    <div class="print-bar no-print">
        <button class="btn-print" onclick="printReceipt()"><i class="fas fa-print"></i> چاپ فاکتور</button>
        <div class="print-hint">سایز کاغذ از پیش‌فرض پرینتر (رول ۸۰ یا A4) خوانده می‌شود؛ در صورت نیاز در پنجرهٔ چاپ مرورگر Paper size را تغییر دهید.</div>
    </div>
    <script>
        function printReceipt() {
            var el = document.getElementById('page-style');
            if (el) el.textContent = '@page { size: auto; margin: 4mm; }';
            window.print();
        }
    </script>

    <div class="receipt">
        <div class="receipt-body">
        <div class="receipt-header">
            <h2><?= htmlspecialchars($shopName) ?></h2>
            <?php if ($shopPhone || $shopAddress): ?>
                <div class="shop-info">
                    <?php if ($shopPhone): ?>تلفن: <?= htmlspecialchars($shopPhone) ?><?php endif; ?>
                    <?php if ($shopPhone && $shopAddress): ?> | <?php endif; ?>
                    <?php if ($shopAddress): ?><?= htmlspecialchars($shopAddress) ?><?php endif; ?>
                </div>
            <?php endif; ?>
            <div style="font-size:10px;color:#999;margin-top:4px;">فاکتور سرویس خودرو</div>
        </div>

        <div class="receipt-row">
            <span class="label">شماره مراجعه:</span>
            <span class="value">#<?= $visit_id ?></span>
        </div>
        <div class="receipt-row">
            <span class="label">تاریخ:</span>
            <span class="value"><?= jdate('Y/m/d', strtotime($visit['visit_date'])) ?></span>
        </div>
        <div class="receipt-row">
            <span class="label">ساعت:</span>
            <span class="value"><?= jdate('H:i', strtotime($visit['visit_date'])) ?></span>
        </div>

        <hr style="border:none;border-top:1px dashed #ccc;margin:8px 0;">

        <div class="receipt-row">
            <span class="label">پلاک:</span>
            <span class="value"><?= plateHtml($visit['plate_number'], 'lg') ?></span>
        </div>
        <div class="receipt-row">
            <span class="label">مدل خودرو:</span>
            <span class="value"><?= htmlspecialchars($visit['model'] ?? '—') ?></span>
        </div>
        <?php if ($visit['color']): ?>
        <div class="receipt-row">
            <span class="label">رنگ:</span>
            <span class="value"><?= htmlspecialchars($visit['color']) ?></span>
        </div>
        <?php endif; ?>
        <?php if ($visit['owner_name']): ?>
        <div class="receipt-row">
            <span class="label">مالک:</span>
            <span class="value"><?= htmlspecialchars($visit['owner_name']) ?></span>
        </div>
        <?php endif; ?>

        <div class="receipt-services">
            <?php foreach ($visitServices as $srv): ?>
                <div class="receipt-service-item">
                    <span><?= htmlspecialchars($srv['service_name']) ?></span>
                    <span><?= number_format($srv['final_price']) ?> تومان</span>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="receipt-total">
            جمع کل: <?= number_format($visit['total_cost']) ?> تومان
        </div>

        <?php if (!empty($paymentList)): ?>
        <div class="receipt-payments">
            <div style="font-weight:700;margin-bottom:4px;">پرداخت‌ها:</div>
            <?php foreach ($paymentList as $pay): ?>
                <div class="pay-item">
                    <span><?= $paymentMethodLabels[$pay['payment_method']] ?? $pay['payment_method'] ?></span>
                    <span><?= number_format($pay['amount']) ?> تومان</span>
                </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="receipt-footer">
            <p>از اعتماد شما متشکریم</p>
            <?php if ($shopPhone): ?>
                <p>تلفن: <?= htmlspecialchars($shopPhone) ?></p>
            <?php endif; ?>
        </div>
        </div>
    </div>

    <div class="back-link no-print">
        <a href="javascript:history.back()">بازگشت</a>
    </div>
</body>
</html>
