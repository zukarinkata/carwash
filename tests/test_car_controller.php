<?php
/**
 * Unit tests for car_controller.php
 */

require_once __DIR__ . '/bootstrap.php';

class CarControllerTest {
    private $passed = 0;
    private $failed = 0;
    
    public function testGetCarByPlate() {
        // This is a mock test - in real scenario would test actual DB
        $result = getCarByPlate('1234567');
        // Since we're using mock, we just verify function exists and returns
        $this->assertNotNull($result, 'getCarByPlate should return a result');
        echo "✓ testGetCarByPlate passed\n";
        $this->passed++;
    }
    
    public function testGetCarById() {
        $result = getCarById(1);
        $this->assertNotNull($result, 'getCarById should return a result');
        echo "✓ testGetCarById passed\n";
        $this->passed++;
    }
    
    public function testCreateCar() {
        $data = [
            'plate_number' => '1234567',
            'model' => 'پراید',
            'color' => 'سفید',
            'owner_name' => 'علی',
            'phone_number' => '09121234567',
            'tier_id' => null,
        ];
        $result = createCar($data);
        $this->assertGreaterThan(0, $result, 'createCar should return car_id');
        echo "✓ testCreateCar passed\n";
        $this->passed++;
    }
    
    public function testSearchCars() {
        $result = searchCars('test');
        $this->assertIsArray($result, 'searchCars should return array');
        echo "✓ testSearchCars passed\n";
        $this->passed++;
    }
    
    public function testGetAllTiers() {
        $result = getAllTiers();
        $this->assertIsArray($result, 'getAllTiers should return array');
        echo "✓ testGetAllTiers passed\n";
        $this->passed++;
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
    
    public function runAll() {
        echo "Running CarController Tests...\n";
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

$test = new CarControllerTest();
$success = $test->runAll();
exit($success ? 0 : 1);
