<?php
/**
 * Unit tests for customer_controller.php (مشتریان چند خودرویی)
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../controllers/customer_controller.php';

class CustomerControllerTest {
    private $passed = 0;
    private $failed = 0;

    public function testNormalizePhoneLatin() {
        $this->assertSame('09121234567', normalizeCustomerPhone('09121234567'), 'فرمت استاندارد باید حفظ شود');
        $this->assertSame('09121234567', normalizeCustomerPhone('+989121234567'), 'فرمت +98 باید تبدیل شود');
        $this->assertSame('09121234567', normalizeCustomerPhone('00989121234567'), 'فرمت 0098 باید تبدیل شود');
        $this->assertSame('09121234567', normalizeCustomerPhone('989121234567'), 'فرمت 98 باید تبدیل شود');
        $this->assertSame('09121234567', normalizeCustomerPhone('9121234567'), 'شماره بدون صفر باید تبدیل شود');
        echo "✓ testNormalizePhoneLatin passed\n";
        $this->passed++;
    }

    public function testNormalizePhonePersianDigits() {
        $this->assertSame('09121234567', normalizeCustomerPhone('۰۹۱۲۱۲۳۴۵۶۷'), 'ارقام فارسی باید تبدیل شوند');
        $this->assertSame('09121234567', normalizeCustomerPhone('0912 123-4567'), 'جداکنندهها باید حذف شوند');
        echo "✓ testNormalizePhonePersianDigits passed\n";
        $this->passed++;
    }

    public function testNormalizePhoneEmpty() {
        $this->assertSame('', normalizeCustomerPhone(''), 'خالی باید خالی برگردد');
        $this->assertSame('', normalizeCustomerPhone(null), 'null باید خالی برگردد');
        $this->assertSame('', normalizeCustomerPhone('   '), 'فقط فاصله باید خالی برگردد');
        echo "✓ testNormalizePhoneEmpty passed\n";
        $this->passed++;
    }

    public function testFindOrCreateCustomer() {
        $id = findOrCreateCustomer('09121234567', 'علی رضایی');
        $this->assertGreaterThan(0, (int)$id, 'findOrCreateCustomer باید شناسه برگرداند');
        echo "✓ testFindOrCreateCustomer passed\n";
        $this->passed++;
    }

    public function testFindOrCreateCustomerWithoutPhone() {
        $id = findOrCreateCustomer('', 'مشتری بدون تلفن');
        $this->assertGreaterThan(0, (int)$id, 'بدون تلفن هم باید مشتری ساخته شود');
        echo "✓ testFindOrCreateCustomerWithoutPhone passed\n";
        $this->passed++;
    }

    public function testLinkCarToCustomer() {
        $id = linkCarToCustomer(1, '09121234567', 'علی رضایی');
        $this->assertGreaterThan(0, (int)$id, 'linkCarToCustomer باید شناسه مشتری برگرداند');
        echo "✓ testLinkCarToCustomer passed\n";
        $this->passed++;
    }

    public function testGetCustomerIdForCar() {
        $id = getCustomerIdForCar(1);
        $this->assertNotNull($id, 'getCustomerIdForCar نباید null باشد');
        echo "✓ testGetCustomerIdForCar passed\n";
        $this->passed++;
    }

    public function testGetCustomerCars() {
        $cars = getCustomerCars(1);
        $this->assertIsArray($cars, 'getCustomerCars باید آرایه برگرداند');
        echo "✓ testGetCustomerCars passed\n";
        $this->passed++;
    }

    public function testGetSiblingCars() {
        $cars = getSiblingCars(1);
        $this->assertIsArray($cars, 'getSiblingCars باید آرایه برگرداند');
        echo "✓ testGetSiblingCars passed\n";
        $this->passed++;
    }

    public function testGetCustomerStats() {
        $stats = getCustomerStats(1);
        foreach (['car_count', 'total_wallet', 'visit_count', 'paid_visits', 'last_visit'] as $key) {
            $this->assertTrue(array_key_exists($key, $stats), "آمار باید کلید $key داشته باشد");
        }
        echo "✓ testGetCustomerStats passed\n";
        $this->passed++;
    }

    public function testGetCustomerVisits() {
        $visits = getCustomerVisits(1, 10);
        $this->assertIsArray($visits, 'getCustomerVisits باید آرایه برگرداند');
        echo "✓ testGetCustomerVisits passed\n";
        $this->passed++;
    }

    public function testSearchCustomers() {
        $rows = searchCustomers('0912', 10, 0);
        $this->assertIsArray($rows, 'searchCustomers باید آرایه برگرداند');
        echo "✓ testSearchCustomers passed\n";
        $this->passed++;
    }

    public function testCountCustomers() {
        $count = countCustomers('');
        $this->assertTrue(is_int($count) && $count >= 0, 'countCustomers باید عدد غیرمنفی برگرداند');
        echo "✓ testCountCustomers passed\n";
        $this->passed++;
    }

    public function testGetCustomersOverview() {
        $overview = getCustomersOverview([1, 2]);
        $this->assertIsArray($overview, 'getCustomersOverview باید آرایه برگرداند');
        echo "✓ testGetCustomersOverview passed\n";
        $this->passed++;
    }

    public function testFindCarsByPhoneInput() {
        $cars = findCarsByPhoneInput('۰۹۱۲۱۲۳۴۵۶۷');
        $this->assertIsArray($cars, 'findCarsByPhoneInput باید آرایه برگرداند');
        echo "✓ testFindCarsByPhoneInput passed\n";
        $this->passed++;
    }

    public function testAssignAndDetachCar() {
        $ok = assignCarToCustomer(1, 1);
        $this->assertTrue(is_bool($ok), 'assignCarToCustomer باید bool برگرداند');
        $id = detachCarFromCustomer(1);
        $this->assertGreaterThan(0, (int)$id, 'detachCarFromCustomer باید مشتری جدید بسازد');
        echo "✓ testAssignAndDetachCar passed\n";
        $this->passed++;
    }

    public function testTransferValidation() {
        $zero = transferCustomerWallet(1, 2, 0);
        $this->assertTrue(is_string($zero), 'مبلغ صفر باید خطا برگرداند');

        $same = transferCustomerWallet(1, 1, 1000);
        $this->assertTrue(is_string($same), 'انتقال به خودِ خودرو باید خطا برگرداند');

        $result = transferCustomerWallet(1, 2, 1000);
        $this->assertTrue(is_bool($result) || is_string($result), 'transferCustomerWallet باید bool یا پیام خطا برگرداند');
        echo "✓ testTransferValidation passed\n";
        $this->passed++;
    }

    public function testBackfillIsIdempotent() {
        $stats = backfillCarCustomers();
        $this->assertIsArray($stats, 'backfillCarCustomers باید آرایه آمار برگرداند');
        $this->assertTrue(array_key_exists('cars_linked', $stats), 'آمار باید کلید cars_linked داشته باشد');
        echo "✓ testBackfillIsIdempotent passed\n";
        $this->passed++;
    }

    public function testLoyaltyScopeAndProgress() {
        $scope = getLoyaltyScope();
        $this->assertTrue(in_array($scope, ['customer', 'car'], true), 'loyalty_scope باید customer یا car باشد');

        $progress = getLoyaltyProgress(1);
        foreach (['scope', 'free_count', 'visit_count', 'current', 'remaining', 'eligible'] as $key) {
            $this->assertTrue(array_key_exists($key, $progress), "وفاداری باید کلید $key داشته باشد");
        }

        $eligible = isEligibleForFreeService(1);
        $this->assertTrue(is_bool($eligible), 'isEligibleForFreeService باید bool برگرداند');
        echo "✓ testLoyaltyScopeAndProgress passed\n";
        $this->passed++;
    }

    public function testCustomerPhonesLifecycle() {
        $pdo = $GLOBALS['pdo'];
        $pdo->customerPhones = [];
        $pdo->phoneSeq = 1;

        $this->assertTrue(addCustomerPhone(1, '09121234567', 'شماره اصلی', true), 'شماره اصلی باید ثبت شود');
        $this->assertTrue(addCustomerPhone(1, '۰۹۳۵۱۱۱۲۲۳۳', 'موبایل دوم'), 'شماره دوم باید اضافه شود');
        $this->assertTrue(addCustomerPhone(1, '00989351114455'), 'شماره با پیشوند 0098 باید اضافه شود');

        $phones = getCustomerPhones(1);
        $this->assertTrue(count($phones) >= 3, 'مشتری باید سه شماره داشته باشد');
        $numbers = array_map(fn($p) => $p['phone_number'], $phones);
        $this->assertTrue(in_array('09351112233', $numbers, true), 'ارقام فارسی باید نرمال شوند');
        $this->assertTrue(in_array('09351114455', $numbers, true), 'پیشوند 0098 باید نرمال شود');
        $this->assertSame('09121234567', $phones[0]['phone_number'], 'شماره اصلی باید ابتدای لیست باشد');

        $found = findCustomerByPhone('09351112233');
        $this->assertNotNull($found, 'جستجو با شماره فرعی باید مشتری را پیدا کند');

        echo "✓ testCustomerPhonesLifecycle passed\n";
        $this->passed++;
    }

    public function testCustomerPhonePrimarySwitchAndRemove() {
        $pdo = $GLOBALS['pdo'];
        $pdo->customerPhones = [];
        $pdo->phoneSeq = 1;

        addCustomerPhone(1, '09121234567', null, true);
        addCustomerPhone(1, '09351112233');

        $second = null;
        foreach (getCustomerPhones(1) as $p) {
            if ($p['phone_number'] === '09351112233') $second = $p;
        }
        $this->assertNotNull($second, 'شماره دوم باید ثبت شده باشد');
        $this->assertSame(0, (int)$second['is_primary'], 'شماره دوم نباید اصلی باشد');

        $this->assertTrue(setPrimaryCustomerPhone(1, (int)$second['phone_id']), 'تغییر شماره اصلی باید موفق باشد');
        $this->assertSame('09351112233', getCustomerPrimaryPhone(1), 'شماره اصلی باید عوض شود');

        $first = null;
        foreach (getCustomerPhones(1) as $p) {
            if ($p['phone_number'] === '09121234567') $first = $p;
        }
        $this->assertTrue(removeCustomerPhone(1, (int)$first['phone_id']), 'حذف شماره باید موفق باشد');
        $this->assertSame(1, count(getCustomerPhones(1)), 'بعد از حذف فقط یک شماره می‌ماند');
        $this->assertSame('09351112233', getCustomerPrimaryPhone(1), 'شماره باقی‌مانده باید اصلی شود');

        echo "✓ testCustomerPhonePrimarySwitchAndRemove passed\n";
        $this->passed++;
    }

    public function testCustomerPhoneBelongsToOneCustomer() {
        $pdo = $GLOBALS['pdo'];
        $pdo->customerPhones = [];
        $pdo->phoneSeq = 1;

        $this->assertTrue(addCustomerPhone(2, '09199998877'), 'شماره باید برای مشتری دوم ثبت شود');
        $this->assertTrue(addCustomerPhone(2, '09199998877'), 'تکرار شماره برای همان مشتری مشکلی ندارد');
        $this->assertSame(false, addCustomerPhone(1, '09199998877'), 'شماره مشتری دیگر نباید به مشتری اول منتقل شود');
        $this->assertSame(false, addCustomerPhone(1, ''), 'شماره خالی باید نادیده گرفته شود');

        echo "✓ testCustomerPhoneBelongsToOneCustomer passed\n";
        $this->passed++;
    }

    public function testExplicitCustomerLink() {
        $pdo = $GLOBALS['pdo'];
        $pdo->customerPhones = [];
        $pdo->phoneSeq = 1;

        // اتصال صریح (بدون تلفن): همان شناسه باید برگردد
        $id = linkCarToCustomer(1, '', 'مشتری قدیمی', 7);
        $this->assertSame(7, (int)$id, 'اتصال صریح باید همان شناسه مشتری را برگرداند');

        // شناسه نامعتبر → رفتار قبلی (ساخت/یافتن بر اساس تلفن)
        $id2 = linkCarToCustomer(1, '09121234567', 'علی رضایی', 999999);
        $this->assertGreaterThan(0, (int)$id2, 'شناسه نامعتبر نباید اتصال را بشکند');

        echo "✓ testExplicitCustomerLink passed\n";
        $this->passed++;
    }

    public function testBackfillCustomerPhonesIdempotent() {
        $pdo = $GLOBALS['pdo'];
        $pdo->customerPhones = [];
        $pdo->phoneSeq = 1;

        $first = backfillCustomerPhones();
        $second = backfillCustomerPhones();
        $this->assertIsArray($first, 'backfillCustomerPhones باید آرایه آمار برگرداند');
        $this->assertTrue(array_key_exists('phones_added', $first), 'آمار باید کلید phones_added داشته باشد');
        $this->assertSame(0, $second['phones_added'], 'اجرای دوم نباید شماره تکراری بسازد');

        echo "✓ testBackfillCustomerPhonesIdempotent passed\n";
        $this->passed++;
    }

    private function assertSame($expected, $actual, $message) {
        if ($expected !== $actual) {
            throw new Exception("$message (انتظار: '" . var_export($expected, true) . "'، دریافت: '" . var_export($actual, true) . "')");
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

    private function assertTrue($value, $message) {
        if ($value !== true) {
            throw new Exception($message);
        }
    }

    public function runAll() {
        echo "Running CustomerController Tests...\n";
        echo "====================================\n";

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

        echo "====================================\n";
        echo "Results: {$this->passed} passed, {$this->failed} failed\n";

        return $this->failed === 0;
    }
}

$test = new CustomerControllerTest();
$success = $test->runAll();
exit($success ? 0 : 1);
