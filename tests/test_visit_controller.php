<?php
/**
 * Unit tests for visit_controller.php
 */

require_once __DIR__ . '/bootstrap.php';

class VisitControllerTest {
    private $passed = 0;
    private $failed = 0;
    
    public function testGetVisitById() {
        $result = getVisitById(1);
        $this->assertHasKey('wallet_balance', $result, 'visit details should include wallet balance for automatic split payment');
        $this->assertEquals(200000, $result['wallet_balance'], 'visit details should use the customer wallet balance');
        echo "✓ testGetVisitById passed\n";
        $this->passed++;
    }
    
    public function testGetTodayQueue() {
        $result = getTodayQueue();
        $this->assertIsArray($result, 'getTodayQueue should return array');
        echo "✓ testGetTodayQueue passed\n";
        $this->passed++;
    }
    
    public function testCalculateServiceCost() {
        $result = calculateServiceCost('شستشوی دستی', 'passenger_domestic');
        $this->assertIsInt($result, 'calculateServiceCost should return int');
        echo "✓ testCalculateServiceCost passed\n";
        $this->passed++;
    }
    
    public function testGetServicePrice() {
        $result = getServicePrice('شستشوی دستی', 'passenger_domestic');
        $this->assertIsInt($result, 'getServicePrice should return int');
        echo "✓ testGetServicePrice passed\n";
        $this->passed++;
    }

    public function testGetServicePriceSkipsTierInGroupOnly() {
        global $pdo;
        $pdo->pricingMode = 'group_only';
        $pdo->tierMultiplier = 2.0;
        $pdo->servicePrice = 100000;

        $result = getServicePrice('شستشوی دستی', 'passenger_domestic', 1);
        $this->assertEquals(100000, $result, 'group_only should ignore tier multiplier');
        echo "✓ testGetServicePriceSkipsTierInGroupOnly passed\n";
        $this->passed++;
    }

    public function testGetServicePriceAppliesTierInGroupAndTier() {
        global $pdo;
        $pdo->pricingMode = 'group_and_tier';
        $pdo->tierMultiplier = 2.0;
        $pdo->servicePrice = 100000;

        $result = getServicePrice('شستشوی دستی', 'passenger_domestic', 1);
        $this->assertEquals(200000, $result, 'group_and_tier should apply tier multiplier');
        $pdo->tierMultiplier = 1.0;
        echo "✓ testGetServicePriceAppliesTierInGroupAndTier passed\n";
        $this->passed++;
    }
    
    public function testGetSummaryReport() {
        $result = getSummaryReport(date('Y-m-01'), date('Y-m-d'));
        $this->assertNotNull($result, 'getSummaryReport should return result');
        echo "✓ testGetSummaryReport passed\n";
        $this->passed++;
    }

    public function testGetOperationalSummary() {
        $result = getOperationalSummary(date('Y-m-01'), date('Y-m-d'));
        $this->assertHasKey('avg_ticket', $result, 'operational summary should include avg_ticket');
        $this->assertHasKey('collection_rate', $result, 'operational summary should include collection_rate');
        $this->assertHasKey('unpaid_count', $result, 'operational summary should include unpaid_count');
        $this->assertIsInt($result['avg_ticket'], 'avg_ticket should be int');
        echo "✓ testGetOperationalSummary passed\n";
        $this->passed++;
    }
    
    private function assertNotNull($value, $message) {
        if ($value === null) {
            throw new Exception($message);
        }
    }
    
    private function assertIsArray($value, $message) {
        if (!is_array($value)) {
            throw new Exception($message);
        }
    }
    
    private function assertIsInt($value, $message) {
        if (!is_int($value)) {
            throw new Exception($message . ' (got: ' . gettype($value) . ')');
        }
    }

    private function assertEquals($expected, $actual, $message) {
        if ($expected !== $actual) {
            throw new Exception($message . ' (expected: ' . $expected . ', got: ' . $actual . ')');
        }
    }

    private function assertHasKey($key, $array, $message) {
        if (!is_array($array) || !array_key_exists($key, $array)) {
            throw new Exception($message);
        }
    }
    
    public function runAll() {
        echo "Running VisitController Tests...\n";
        echo "==============================\n";
        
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
        
        echo "==============================\n";
        echo "Results: {$this->passed} passed, {$this->failed} failed\n";
        
        return $this->failed === 0;
    }
}

$test = new VisitControllerTest();
$success = $test->runAll();
exit($success ? 0 : 1);
