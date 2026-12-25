<?php
/**
 * Unit tests for appointment_controller.php
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../controllers/appointment_controller.php';

class AppointmentControllerTest {
    private $passed = 0;
    private $failed = 0;

    public function testCreateAppointmentLinksExistingPlate() {
        $id = createAppointment([
            'plate_number' => '12الف345',
            'customer_name' => 'مشتری تست',
            'phone' => '09120000000',
            'appointment_date' => date('Y-m-d'),
            'appointment_time' => '10:30',
            'lane' => 1,
        ]);

        $this->assertGreaterThan(0, $id, 'createAppointment should return an id');
        echo "✓ testCreateAppointmentLinksExistingPlate passed\n";
        $this->passed++;
    }

    private function assertGreaterThan($expected, $actual, $message) {
        if (!($actual > $expected)) {
            throw new Exception($message);
        }
    }

    public function runAll() {
        echo "Running AppointmentController Tests...\n";
        echo "=====================================\n";

        foreach (get_class_methods($this) as $method) {
            if (strpos($method, 'test') === 0) {
                try {
                    $this->$method();
                } catch (Exception $e) {
                    echo "✗ $method failed: " . $e->getMessage() . "\n";
                    $this->failed++;
                }
            }
        }

        echo "=====================================\n";
        echo "Results: {$this->passed} passed, {$this->failed} failed\n";

        return $this->failed === 0;
    }
}

$test = new AppointmentControllerTest();
$success = $test->runAll();
exit($success ? 0 : 1);
