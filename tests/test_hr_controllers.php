<?php
// Integration test for HR (employees, attendance, expenses) controllers.
// Requires a running MySQL/MariaDB with the `carwash` database from sql/schema.sql.
// Usage: php tests/test_hr_controllers.php
define('CARWASH_TEST_MODE', false);
$_SERVER['SCRIPT_NAME'] = '/carwash/tests/test_hr_controllers.php';
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../controllers/employee_controller.php';
require_once __DIR__ . '/../controllers/attendance_controller.php';
require_once __DIR__ . '/../controllers/expense_controller.php';

$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (['employees', 'employee_attendance', 'expenses'] as $t) {
    $pdo->exec("TRUNCATE TABLE `$t`");
}
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

$pass = 0; $fail = 0;
function check(string $name, bool $cond): void {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  PASS: $name\n"; }
    else { $fail++; echo "  FAIL: $name\n"; }
}

echo "--- Employee validation ---\n";
$valid = ['first_name' => 'علی', 'last_name' => 'رضایی', 'employment_date' => '2025-01-15',
          'mobile_phone' => '09123456789', 'monthly_salary' => '15000000', 'commission_percentage' => '5'];
check('valid data has no errors', validateEmployeeData($valid) === []);
check('missing first_name detected', in_array('نام الزامی است.', validateEmployeeData(['last_name' => 'x', 'employment_date' => '2025-01-01', 'monthly_salary' => 1, 'commission_percentage' => 0])));
check('bad mobile detected', count(validateEmployeeData(array_merge($valid, ['mobile_phone' => '12345']))) === 1);
check('bad date detected', count(validateEmployeeData(array_merge($valid, ['employment_date' => '2025-13-40']))) === 1);
check('negative salary detected', count(validateEmployeeData(array_merge($valid, ['monthly_salary' => '-5']))) === 1);
check('commission > 100 detected', count(validateEmployeeData(array_merge($valid, ['commission_percentage' => '150']))) === 1);

echo "--- Employee CRUD ---\n";
$id1 = createEmployee($valid);
check('createEmployee returns id', $id1 > 0);
$emp = getEmployee($id1);
check('getEmployee finds created row', $emp !== null && $emp['first_name'] === 'علی' && (float)$emp['monthly_salary'] === 15000000.0);
$id2 = createEmployee(['first_name' => 'Sara', 'last_name' => 'Ahmadi', 'employment_date' => '2024-06-01', 'mobile_phone' => '', 'monthly_salary' => 0, 'commission_percentage' => 10]);
check('second employee created (empty mobile ok)', $id2 > $id1);
check('getEmployees lists both', count(getEmployees(false)) === 2);
check('getEmployees search works', count(getEmployees(false, 'Sara')) === 1);
$valid['first_name'] = 'علیرضا';
check('updateEmployee works', updateEmployee($id1, $valid));
check('update persisted', getEmployee($id1)['first_name'] === 'علیرضا');
check('deleteEmployee soft-deletes', deleteEmployee($id2));
check('deleted employee inactive', getEmployee($id2)['is_active'] == 0);
check('active filter excludes deleted', count(getEmployees(true)) === 1);
check('countActiveEmployees', countActiveEmployees() === 1);

echo "--- Attendance validation ---\n";
$att = ['employee_id' => $id1, 'attendance_date' => '2026-08-28', 'check_in' => '08:00', 'check_out' => '17:00', 'status' => 'present'];
check('valid attendance has no errors', validateAttendanceData($att) === []);
check('bad employee detected', count(validateAttendanceData(array_merge($att, ['employee_id' => 99999]))) >= 1);
check('bad status detected', count(validateAttendanceData(array_merge($att, ['status' => 'holiday']))) === 1);
check('check_out before check_in detected', count(validateAttendanceData(array_merge($att, ['check_out' => '07:00']))) === 1);
check('bad time format detected', count(validateAttendanceData(array_merge($att, ['check_in' => 'abc']))) === 1);
check('inactive employee rejected', count(validateAttendanceData(array_merge($att, ['employee_id' => $id2]))) >= 1);

echo "--- Attendance CRUD ---\n";
$attId = createAttendance($att);
check('createAttendance returns id', $attId > 0);
check('getAttendanceRecord joins employee', getAttendanceRecord($attId)['first_name'] === 'علیرضا');
check('duplicate employee/date rejected by unique key', getAttendanceByEmployeeAndDate($id1, '2026-08-28') !== null);
check('updateAttendance works', updateAttendance($attId, ['check_in' => '08:30', 'check_out' => '18:00', 'status' => 'late', 'notes' => 'ترافیک']));
$updated = getAttendanceRecord($attId);
check('attendance update persisted', $updated['status'] === 'late' && $updated['check_in'] === '08:30:00');
check('attendanceWorkedHours correct', attendanceWorkedHours('08:30:00', '18:00:00') === 9.5);
check('attendanceWorkedHours null on missing', attendanceWorkedHours(null, '18:00') === null);
$attId2 = createAttendance(['employee_id' => $id1, 'attendance_date' => '2026-08-27', 'check_in' => '08:00', 'check_out' => null, 'status' => 'present']);
check('date filter works', count(getAttendanceRecords('2026-08-27')) === 1);
check('employee filter works', count(getAttendanceRecords(null, $id1)) === 2);
$attIdToday = createAttendance(['employee_id' => $id1, 'attendance_date' => date('Y-m-d'), 'check_in' => '08:00', 'check_out' => null, 'status' => 'present']);
check('today record created for check-out', $attIdToday > 0);
check('check-out recorded', recordCheckOut($id1) && getAttendanceByEmployeeAndDate($id1, date('Y-m-d'))['check_out'] !== null);
check('check-out without record fails', recordCheckOut(99999) === false);
check('upsertAttendance updates existing', upsertAttendance($id1, '2026-08-27', '09:00', null, 'present') === $attId2);
check('deleteAttendance works', deleteAttendance($attId2) && getAttendanceRecord($attId2) === null);

echo "--- Expense validation ---\n";
$exp = ['title' => 'خرید شامپو', 'amount' => '500000', 'category' => 'consumable_materials', 'expense_date' => '2026-08-28'];
check('valid expense has no errors', validateExpenseData($exp) === []);
check('empty title detected', count(validateExpenseData(array_merge($exp, ['title' => ' ']))) === 1);
check('zero amount detected', count(validateExpenseData(array_merge($exp, ['amount' => '0']))) === 1);
check('bad category detected', count(validateExpenseData(array_merge($exp, ['category' => 'other']))) === 1);
check('bad date detected', count(validateExpenseData(array_merge($exp, ['expense_date' => 'oops']))) === 1);

echo "--- Expense CRUD ---\n";
check('all six categories available', count(EXPENSE_CATEGORIES) === 6);
$e1 = createExpense($exp);
$e2 = createExpense(['title' => 'اجاره مرداد', 'amount' => 20000000, 'category' => 'rent', 'expense_date' => '2026-08-01']);
$e3 = createExpense(['title' => 'حقوق علی', 'amount' => 15000000, 'category' => 'salaries_wages', 'expense_date' => '2026-08-28']);
check('createExpense returns ids', $e1 > 0 && $e2 > $e1 && $e3 > $e2);
check('getExpense works', getExpense($e1)['title'] === 'خرید شامپو');
check('category filter works', count(getExpenses('rent')) === 1);
check('date range filter works', count(getExpenses(null, '2026-08-02', '2026-08-28')) === 2);
$totals = getExpenseTotalsByCategory();
check('totals by category correct', $totals['rent']['total'] === 20000000.0 && $totals['rent']['count'] === 1);
check('grand total correct', getExpenseTotal() === 35500000.0);
check('updateExpense works', updateExpense($e1, ['title' => 'خرید شامپو و اسفنج', 'amount' => 600000, 'category' => 'consumable_materials', 'expense_date' => '2026-08-28', 'notes' => null]));
check('expense update persisted', (float)getExpense($e1)['amount'] === 600000.0);
check('deleteExpense works', deleteExpense($e3) && getExpense($e3) === null);
check('grand total after delete', getExpenseTotal() === 20600000.0);

echo "\nResult: $pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);

