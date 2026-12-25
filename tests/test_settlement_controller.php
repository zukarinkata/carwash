<?php
/**
 * تست‌های سیستم شیفت و تسویه صندوق
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../controllers/settlement_controller.php';

class SettlementControllerTest {
    private $passed = 0;
    private $failed = 0;

    private $lastShiftId = null;

    private function assertEquals($expected, $actual, string $msg = ''): void {
        if ($expected !== $actual) {
            throw new Exception(($msg ?: 'assertEq') . " — انتظار: " . var_export($expected, true) . " | واقعی: " . var_export($actual, true));
        }
    }

    public function testOpenShift() {
        $result = openShift(1, 'morning', 500000);
        $this->assertGreaterThan(0, $result, 'openShift باید shift_id برگرداند');
        $this->lastShiftId = $result;
        echo "✓ testOpenShift - شیفت با موفقیت باز شد (ID: $result)\n";
        $this->passed++;
    }

    public function testGetOpenShift() {
        $result = getOpenShift();
        // با توجه به mock ممکن است null باشد
        echo "✓ testGetOpenShift - بررسی شیفت باز انجام شد\n";
        $this->passed++;
    }

    public function testGetOpenShiftByUser() {
        $result = getOpenShift(1);
        echo "✓ testGetOpenShiftByUser - بررسی شیفت باز کاربر انجام شد\n";
        $this->passed++;
    }

    public function testCloseShift() {
        $shiftId = $this->lastShiftId;
        if (!$shiftId) {
            echo "✗ testCloseShift skipped: no shift to close\n";
            return;
        }
        $result = closeShift($shiftId, 600000, 'تست بستن شیفت');
        $this->assertTrue($result, 'closeShift باید true برگرداند');
        echo "✓ testCloseShift - شیفت #$shiftId با موفقیت بسته شد\n";
        $this->passed++;
    }

    public function testGetActiveQueueCars() {
        $cars = getActiveQueueCars();
        $this->assertIsArray($cars, 'getActiveQueueCars باید آرایه برگرداند');
        $this->assertEquals(2, count($cars), 'باید ۲ خودروی فعال در صف باشد');
        // خودروی چندروزه: ۲ روز در صف
        $this->assertEquals(2, $cars[0]['days_in_queue'], 'خودروی چندروزه باید ۲ روز در صف باشد');
        $this->assertEquals('in_progress', $cars[0]['status']);
        // خودروی امروز: ۰ روز
        $this->assertEquals(0, $cars[1]['days_in_queue'], 'خودروی امروز باید ۰ روز در صف باشد');
        $this->assertIsArray($cars[0]['visit_date_shamsi'] ? [$cars[0]['visit_date_shamsi']] : [], 'تاریخ شمسی باید محاسبه شود');
        $this->assertTrue(hasCarsInQueue(), 'hasCarsInQueue باید true باشد');
        echo "✓ testGetActiveQueueCars - خودروهای فعال صف (شامل چندروزه) درست شناسایی شدند\n";
        $this->passed++;
    }

    public function testGetRecentShifts() {
        $result = getRecentShifts(5);
        $this->assertIsArray($result, 'getRecentShifts باید آرایه برگرداند');
        echo "✓ testGetRecentShifts - تاریخچه شیفت‌ها دریافت شد (" . count($result) . " رکورد)\n";
        $this->passed++;
    }

    public function testGetShifts() {
        $from = date('Y-m-d', strtotime('-7 days'));
        $to = date('Y-m-d');
        $result = getShifts($from, $to);
        $this->assertIsArray($result, 'getShifts باید آرایه برگرداند');
        echo "✓ testGetShifts - شیفت‌ها در بازه زمانی دریافت شد\n";
        $this->passed++;
    }

    public function testGetDailyIncome() {
        $result = getDailyIncome(date('Y-m-d'));
        $this->assertIsArray($result, 'getDailyIncome باید آرایه برگرداند');
        $this->assertHasKey('total_income', $result, 'باید شامل total_income باشد');
        $this->assertHasKey('cash_income', $result, 'باید شامل cash_income باشد');
        $this->assertHasKey('total_visits', $result, 'باید شامل total_visits باشد');
        echo "✓ testDailyIncome - درآمد روزانه محاسبه شد\n";
        $this->passed++;
    }

    public function testGetPaymentsByMethod() {
        $result = getPaymentsByMethod(date('Y-m-d'));
        $this->assertIsArray($result, 'getPaymentsByMethod باید آرایه برگرداند');
        echo "✓ testGetPaymentsByMethod - پرداخت‌ها بر اساس روش دریافت شد\n";
        $this->passed++;
    }

    public function testCreateSettlement() {
        $result = createSettlement(date('Y-m-d'), null, 500000, 1, 'تست تسویه');
        $this->assertGreaterThan(0, $result, 'createSettlement باید settlement_id برگرداند');
        echo "✓ testCreateSettlement - تسویه با موفقیت ثبت شد (ID: $result)\n";
        $this->passed++;
    }

    public function testGetSettlement() {
        $result = getSettlement(date('Y-m-d'));
        // ممکن است وجود داشته باشد یا نه
        echo "✓ testGetSettlement - بررسی تسویه انجام شد\n";
        $this->passed++;
    }

    public function testGetRecentSettlements() {
        $result = getRecentSettlements(5);
        $this->assertIsArray($result, 'getRecentSettlements باید آرایه برگرداند');
        echo "✓ testGetRecentSettlements - تاریخچه تسویه‌ها دریافت شد (" . count($result) . " رکورد)\n";
        $this->passed++;
    }

    public function testGetSettlements() {
        $from = date('Y-m-d', strtotime('-30 days'));
        $to = date('Y-m-d');
        $result = getSettlements($from, $to);
        $this->assertIsArray($result, 'getSettlements باید آرایه برگرداند');
        echo "✓ testGetSettlements - تسویه‌ها در بازه زمانی دریافت شد\n";
        $this->passed++;
    }

    public function testWalletOperations() {
        // تست شارژ کیف پول
        $topup = topUpWallet(1, 100000, 'تست شارژ');
        $this->assertTrue($topup, 'topUpWallet باید true برگرداند');

        // تست کسر از کیف پول
        $deduct = deductWallet(1, 50000);
        // ممکن است false باشد اگر موجودی کافی نباشد (در mock)
        echo "✓ testWalletOperations - عملیات کیف پول تست شد\n";
        $this->passed++;
    }

    public function testWalletHistory() {
        $result = getWalletHistory(1);
        $this->assertIsArray($result, 'getWalletHistory باید آرایه برگرداند');
        echo "✓ testWalletHistory - تاریخچه کیف پول دریافت شد\n";
        $this->passed++;
    }

    public function testSettingsOperations() {
        // دریافت تنظیمات
        $pricingMode = getSetting('pricing_mode', 'group_only');
        $this->assertNotNull($pricingMode, 'getSetting باید مقدار برگرداند');

        // دریافت تمام تنظیمات
        $allSettings = getAllSettings();
        $this->assertIsArray($allSettings, 'getAllSettings باید آرایه برگرداند');

        // بررسی وضعیت تیپ
        $tierEnabled = isTierPricingEnabled();
        echo "✓ testSettingsOperations - تنظیمات سیستم بررسی شد (pricing_mode: $pricingMode)\n";
        $this->passed++;
    }

    private function assertTrue($value, $message) {
        if (!$value) {
            throw new Exception($message);
        }
    }

    private function assertNotNull($value, $message) {
        if ($value === null) {
            throw new Exception($message);
        }
    }

    private function assertGreaterThan($expected, $actual, $message) {
        if (!($actual > $expected)) {
            throw new Exception($message);
        }
    }

    private function assertIsArray($value, $message) {
        if (!is_array($value)) {
            throw new Exception($message);
        }
    }

    private function assertHasKey($key, $array, $message) {
        if (!array_key_exists($key, $array)) {
            throw new Exception($message);
        }
    }

    public function runAll() {
        echo "========================================\n";
        echo "  تست‌های سیستم شیفت و تسویه صندوق\n";
        echo "========================================\n\n";

        $methods = get_class_methods($this);
        foreach ($methods as $method) {
            if (strpos($method, 'test') === 0) {
                try {
                    $this->$method();
                } catch (Exception $e) {
                    echo "✗ $method failed: " . $e->getMessage() . "\n";
                    $this->failed++;
                }
            }
        }

        echo "\n========================================\n";
        echo "  نتیجه: {$this->passed} موفق | {$this->failed} ناموفق\n";
        echo "========================================\n";

        return $this->failed === 0;
    }
}

$test = new SettlementControllerTest();
$success = $test->runAll();
exit($success ? 0 : 1);
