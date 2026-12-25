<?php
// bootstrap for tests

// Set timezone
date_default_timezone_set('Asia/Tehran');
define('CARWASH_TEST_MODE', true);

// Mock database for testing
class MockPDO {
    private $data = [];
    public $lastStatement = null;
    public $pricingMode = 'group_and_tier';
    public $tierMultiplier = 1.0;
    public $servicePrice = 100000;
    public $customerPhones = []; // phone_number => row
    public $phoneSeq = 1;

    public function prepare($sql) {
        $this->lastStatement = new MockPDOStatement($sql, $this);
        return $this->lastStatement;
    }

    public function query($sql) {
        $this->lastStatement = new MockPDOStatement($sql, $this);
        return $this->lastStatement;
    }

    public function lastInsertId() {
        return 1;
    }

    public function beginTransaction() { return true; }
    public function commit() { return true; }
    public function rollBack() { return true; }

    // --- فروشگاه درون‌حافظه‌ای جدول customer_phones برای تست‌های چند-شماره‌ای ---
    public function runCustomerPhones(string $sql, array $params = []) {
        $s = strtolower($sql);
        if (strpos($s, 'customer_phones') === false) return null;

        if (strpos($s, 'insert into customer_phones') !== false) {
            $cid = (int)($params[0] ?? 0);
            $num = (string)($params[1] ?? '');
            if ($num !== '' && !isset($this->customerPhones[$num])) {
                $this->customerPhones[$num] = [
                    'phone_id' => $this->phoneSeq++,
                    'customer_id' => $cid,
                    'phone_number' => $num,
                    'label' => $params[2] ?? null,
                    'is_primary' => (int)($params[3] ?? 0),
                ];
            }
            return [];
        }

        if (strpos($s, 'delete from customer_phones') !== false) {
            $pid = (int)($params[0] ?? 0);
            $cid = (int)($params[1] ?? 0);
            foreach ($this->customerPhones as $k => $r) {
                if ((int)$r['phone_id'] === $pid && (int)$r['customer_id'] === $cid) unset($this->customerPhones[$k]);
            }
            return [];
        }

        if (strpos($s, 'update customer_phones') !== false) {
            if (strpos($s, 'set is_primary = 0') !== false && strpos($s, 'phone_number <>') !== false) {
                $cid = (int)($params[0] ?? 0);
                $keep = (string)($params[1] ?? '');
                foreach ($this->customerPhones as $k => &$r) {
                    if ((int)$r['customer_id'] === $cid && $k !== $keep) $r['is_primary'] = 0;
                }
                unset($r);
            } elseif (strpos($s, 'set is_primary = 0') !== false) {
                $cid = (int)($params[0] ?? 0);
                foreach ($this->customerPhones as $k => &$r) {
                    if ((int)$r['customer_id'] === $cid) $r['is_primary'] = 0;
                }
                unset($r);
            } elseif (strpos($s, 'set is_primary = 1') !== false) {
                $pid = (int)($params[0] ?? 0);
                $cid = (int)($params[1] ?? 0);
                foreach ($this->customerPhones as $k => &$r) {
                    if ((int)$r['phone_id'] === $pid && (int)$r['customer_id'] === $cid) $r['is_primary'] = 1;
                }
                unset($r);
            } elseif (strpos($s, 'set label') !== false) {
                $pid = (int)($params[1] ?? 0);
                foreach ($this->customerPhones as $k => &$r) {
                    if ((int)$r['phone_id'] === $pid) $r['label'] = $params[0];
                }
                unset($r);
            }
            return [];
        }

        if (strpos($s, 'from customer_phones') === false) return null;

        if (strpos($s, 'count(') !== false) {
            if (strpos($s, 'where customer_id = ?') !== false) {
                $cid = (int)($params[0] ?? 0);
                return [['cnt' => count(array_filter($this->customerPhones, fn($r) => (int)$r['customer_id'] === $cid))]];
            }
            return [['cnt' => count($this->customerPhones)]];
        }

        if (strpos($s, 'where phone_number = ?') !== false) {
            $num = (string)($params[0] ?? '');
            return isset($this->customerPhones[$num]) ? [$this->customerPhones[$num]] : [];
        }

        if (strpos($s, 'where phone_id = ?') !== false) {
            $pid = (int)($params[0] ?? 0);
            $cid = (int)($params[1] ?? 0);
            foreach ($this->customerPhones as $r) {
                if ((int)$r['phone_id'] === $pid && (int)$r['customer_id'] === $cid) return [$r];
            }
            return [];
        }

        if (strpos($s, 'where customer_id = ?') !== false) {
            $cid = (int)($params[0] ?? 0);
            $rows = array_values(array_filter($this->customerPhones, fn($r) => (int)$r['customer_id'] === $cid));
            usort($rows, function ($a, $b) {
                if ((int)$a['is_primary'] !== (int)$b['is_primary']) return (int)$b['is_primary'] - (int)$a['is_primary'];
                return (int)$a['phone_id'] - (int)$b['phone_id'];
            });
            return $rows;
        }

        return array_values($this->customerPhones);
    }
}

class MockPDOStatement {
    private $sql;
    private $pdo;
    private $params = [];
    private $resolved = false;
    private $phoneRows = null;

    public function __construct($sql, $pdo) {
        $this->sql = $sql;
        $this->pdo = $pdo;
    }

    // جدول customer_phones درون‌حافظه‌ای شبیه‌سازی می‌شود؛ برای بقیه کوئری‌ها null برمی‌گردد
    private function resolvePhoneRows() {
        if ($this->resolved) return $this->phoneRows;
        $rows = $this->pdo->runCustomerPhones($this->sql, $this->params);
        if ($rows !== null) {
            $this->phoneRows = $rows;
            $this->resolved = true;
        }
        return $this->phoneRows;
    }

    public function execute($params = []) {
        $this->params = $params;
        $this->resolvePhoneRows();
        return true;
    }

    public function fetch() {
        $rows = $this->resolvePhoneRows();
        if ($this->resolved) return $rows[0] ?? false;
        $sql = strtolower($this->sql);

        // --- مشتریان چند خودرویی (customer_controller) ---
        if (strpos($sql, 'from customers') !== false) {
            return [
                'customer_id' => 1,
                'full_name' => 'مشتری تست',
                'phone_number' => '09121234567',
                'owner_name' => 'مشتری تست',
            ];
        }
        if (strpos($sql, 'from cars') !== false && strpos($sql, 'customer_id') !== false && strpos($sql, 'car_id = ?') !== false) {
            return [
                'car_id' => 1,
                'customer_id' => 1,
                'owner_name' => 'مشتری تست',
                'phone_number' => '09121234567',
                'wallet_balance' => 200000,
            ];
        }
        if (strpos($sql, 'as car_count') !== false) {
            return ['car_count' => 2, 'total_wallet' => 500000];
        }
        if (strpos($sql, 'select car_id, owner_name, phone_number, customer_id from cars') !== false) {
            return [];
        }

        if (strpos($sql, 'select car_id from cars') !== false) {
            return ['car_id' => 7];
        }

        if (strpos($sql, 'from car_visits v') !== false && strpos($sql, 'where v.visit_id') !== false) {
            return [
                'visit_id' => 1,
                'car_id' => 1,
                'plate_number' => '12الف345',
                'model' => 'پژو 206',
                'color' => 'سفید',
                'owner_name' => 'مشتری تست',
                'phone_number' => '09120000000',
                'type_group' => 'passenger_domestic',
                'tier_id' => null,
                'wallet_balance' => 200000,
                'tier_name' => null,
                'tier_multiplier' => null,
                'services_list' => 'شستشوی دستی',
                'paid_amount' => 50000,
                'total_cost' => 100000,
                'payment_status' => 'partial',
                'status' => 'waiting',
                'visit_date' => date('Y-m-d H:i:s'),
                'estimated_completion_time' => date('Y-m-d H:i:s', strtotime('+30 minutes')),
                'actual_completion_time' => null,
            ];
        }

        if (strpos($sql, 'count(*) as visit_count') !== false) {
            return ['visit_count' => 5, 'total_cost' => 1000000, 'total_income' => 750000];
        }

        if (strpos($sql, 'unpaid_count') !== false) {
            return [
                'unpaid_count' => 1,
                'partial_count' => 1,
                'canceled_count' => 0,
                'avg_completion_minutes' => 42.4,
            ];
        }

        if (strpos($sql, 'select wallet_balance from cars') !== false) {
            return ['wallet_balance' => 200000];
        }

        if (strpos($sql, 'cash_income') !== false && strpos($sql, 'from visit_payments') !== false) {
            return [
                'total_income' => 200000,
                'cash_income' => 100000,
                'pos_income' => 50000,
                'wallet_income' => 25000,
                'c2c_income' => 25000,
            ];
        }

        if (strpos($sql, 'paid_visits') !== false && strpos($sql, 'from car_visits') !== false) {
            return [
                'total_visits' => 5,
                'paid_visits' => 3,
                'unpaid_visits' => 2,
            ];
        }

        // For closeShift - return open shift data
        if (strpos($sql, 'from shifts') !== false && strpos($sql, 'status') !== false) {
            return [
                'shift_id' => 1,
                'opening_cash' => 500000,
                'start_time' => date('Y-m-d H:i:s'),
                'end_time' => null,
                'status' => 'open'
            ];
        }
        
        // For closeShift - return cash sum
        if (strpos($sql, 'cash_sum') !== false || strpos($sql, 'payment_method') !== false) {
            return ['cash_sum' => 100000, 'cnt' => 1, 'total_income' => 200000, 'total_visits' => 5];
        }
        
        // For getOpenShift - return shift or null
        if (strpos($sql, 'from shifts') !== false) {
            return [
                'shift_id' => 1,
                'user_id' => 1,
                'shift_type' => 'morning',
                'opening_cash' => 500000,
                'start_time' => date('Y-m-d H:i:s'),
                'end_time' => null,
                'status' => 'open',
                'username' => 'admin'
            ];
        }
        
        // For getSetting
        if (strpos($sql, 'from settings') !== false) {
            return ['setting_value' => $this->pdo->pricingMode];
        }

        if (strpos($sql, 'from service_pricing') !== false) {
            return ['price' => $this->pdo->servicePrice];
        }

        if (strpos($sql, 'from tiers') !== false) {
            return ['multiplier' => $this->pdo->tierMultiplier, 'name' => 'تیپ تست'];
        }
        
        return ['cnt' => 1, 'c' => 1, 's' => 100000, 'price' => 100000];
    }
    
    public function fetchAll() {
        $rows = $this->resolvePhoneRows();
        if ($this->resolved) return $rows;
        $sql = strtolower($this->sql);
        // برای getActiveQueueCars: خودروی در انتظار ۲ روز پیش (خدمت چندروزه) + خودروی امروز
        if (strpos($sql, 'from car_visits v') !== false && strpos($sql, 'status in ("waiting", "in_progress")') !== false && strpos($sql, 'order by v.visit_date asc') !== false) {
            return [
                [
                    'visit_id' => 10,
                    'visit_date' => date('Y-m-d H:i:s', strtotime('-2 days')),
                    'estimated_completion_time' => null,
                    'status' => 'in_progress',
                    'plate_number' => '12الف345',
                    'owner_name' => 'مشتری چندروزه',
                    'services_list' => 'صافکاری',
                ],
                [
                    'visit_id' => 11,
                    'visit_date' => date('Y-m-d H:i:s'),
                    'estimated_completion_time' => null,
                    'status' => 'waiting',
                    'plate_number' => '45ب678',
                    'owner_name' => 'مشتری امروز',
                    'services_list' => 'شستشوی دستی',
                ],
            ];
        }
        return [];
    }
    
    public function fetchColumn() {
        $rows = $this->resolvePhoneRows();
        if ($this->resolved) {
            $first = $rows[0] ?? false;
            if (is_array($first)) {
                foreach ($first as $v) return $v;
                return false;
            }
            return $first;
        }
        $sql = strtolower($this->sql);
        if (strpos($sql, 'from settings') !== false && strpos($sql, 'pricing_mode') !== false) {
            return $this->pdo->pricingMode;
        }
        return 1;
    }
}

$GLOBALS['pdo'] = new MockPDO();
$pdo = $GLOBALS['pdo'];

// Include the functions to test
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../controllers/car_controller.php';
require_once __DIR__ . '/../controllers/visit_controller.php';
require_once __DIR__ . '/../controllers/loyalty_controller.php';

echo "Bootstrap loaded successfully.\n";
