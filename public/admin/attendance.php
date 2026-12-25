<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAdmin();
require_once __DIR__ . '/../../controllers/attendance_controller.php';
require_once __DIR__ . '/../../includes/jdf.php';

$page_title = 'حضور و غیاب کارکنان';
require_once __DIR__ . '/../../includes/header.php';

$today = date('Y-m-d');

// ---- فیلترها ----
$filterEmployee = (int)($_GET['employee_id'] ?? 0);
$from = trim($_GET['from'] ?? '');
$to = trim($_GET['to'] ?? '');
// سازگاری با لینک‌های قدیمی (?date=...) و نرمال‌سازی تاریخ شمسی
$legacyDate = trim($_GET['date'] ?? '');
if ($legacyDate !== '' && $from === '' && $to === '') {
    $from = $to = $legacyDate;
}
if ($from !== '') $from = normalize_date_input($from);
if ($to !== '')   $to   = normalize_date_input($to);

$dateEqual = ($from !== '' && $from === $to);
$records = getAttendanceRecords(
    $dateEqual ? $from : null,
    $filterEmployee ?: null,
    !$dateEqual && $from !== '' ? $from : null,
    !$dateEqual && $to !== '' ? $to : null
);

$activeEmployees = getEmployees(true);
$todayRecords = getAttendanceRecords($today);
$todayByEmployee = [];
foreach ($todayRecords as $tr) {
    $todayByEmployee[(int)$tr['employee_id']] = $tr;
}

$statusMeta = [
    'present'  => ['label' => 'حاضر',   'bg' => '#d1fae5', 'fg' => '#065f46'],
    'late'     => ['label' => 'تأخیر',  'bg' => '#fef3c7', 'fg' => '#92400e'],
    'leave'    => ['label' => 'مرخصی',  'bg' => '#ede9fe', 'fg' => '#5b21b6'],
    'half_day' => ['label' => 'نیم‌روز', 'bg' => '#e0e7ff', 'fg' => '#3730a3'],
    'absent'   => ['label' => 'غایب',   'bg' => '#fee2e2', 'fg' => '#991b1b'],
];

$todaySummary = ['present' => 0, 'late' => 0, 'leave' => 0, 'half_day' => 0, 'absent' => 0];
foreach ($todayRecords as $tr) {
    if (isset($todaySummary[$tr['status']])) $todaySummary[$tr['status']]++;
}
$noStatusCount = max(0, count($activeEmployees) - count($todayRecords));

function attBadge(string $status, array $statusMeta): string {
    $m = $statusMeta[$status] ?? null;
    if (!$m) return '<span style="font-size:0.75rem;color:var(--gray-500);">' . htmlspecialchars($status) . '</span>';
    return '<span style="background:' . $m['bg'] . ';color:' . $m['fg'] . ';padding:3px 10px;border-radius:12px;font-size:0.75rem;font-weight:700;">' . $m['label'] . '</span>';
}
?>

<style>
.att-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(300px, 1fr)); gap:0.9rem; }
.att-card { background:#fff; border:1px solid var(--gray-200); border-radius:14px; padding:0.9rem 1rem; box-shadow:0 1px 3px rgba(15,23,42,0.05); }
.att-card-head { display:flex; align-items:center; gap:0.65rem; margin-bottom:0.6rem; }
.att-avatar { width:38px; height:38px; border-radius:50%; background:var(--primary-light); color:var(--primary); display:flex; align-items:center; justify-content:center; font-weight:800; flex:0 0 auto; }
.att-card-head strong { display:block; font-size:0.92rem; color:var(--gray-800); }
.att-card-head small { color:var(--gray-500); font-size:0.72rem; }
.att-status-chips { display:flex; flex-wrap:wrap; gap:5px; margin-bottom:0.55rem; }
.att-chip { border:1px solid var(--gray-200); background:var(--gray-50); color:var(--gray-600); border-radius:20px; padding:3px 11px; font-size:0.72rem; font-weight:700; cursor:pointer; transition:all .15s; }
.att-chip:hover { border-color:var(--primary); color:var(--primary); }
.att-chip.active { border:none; }
.att-times { display:flex; align-items:center; justify-content:space-between; gap:6px; font-size:0.75rem; color:var(--gray-600); border-top:1px dashed var(--gray-200); padding-top:0.55rem; }
.att-times .io-btns { display:flex; gap:5px; }
.att-mini-btn { border:none; border-radius:8px; padding:4px 10px; font-size:0.72rem; font-weight:700; cursor:pointer; }
.att-summary { display:flex; flex-wrap:wrap; gap:0.6rem; margin-bottom:1rem; }
.att-summary .pill { display:inline-flex; align-items:center; gap:6px; padding:6px 14px; border-radius:20px; font-size:0.8rem; font-weight:700; }
@media (max-width: 600px) { .att-grid { grid-template-columns:1fr; } }
</style>

<div class="page-header">
    <h2><i class="fas fa-calendar-check"></i> حضور و غیاب کارکنان</h2>
</div>

<!-- خلاصه امروز -->
<div class="att-summary">
    <span class="pill" style="background:#d1fae5;color:#065f46;"><i class="fas fa-user-check"></i> حاضر: <?= $todaySummary['present'] ?></span>
    <span class="pill" style="background:#fef3c7;color:#92400e;"><i class="fas fa-clock"></i> تأخیر: <?= $todaySummary['late'] ?></span>
    <span class="pill" style="background:#ede9fe;color:#5b21b6;"><i class="fas fa-plane-departure"></i> مرخصی: <?= $todaySummary['leave'] ?></span>
    <span class="pill" style="background:#e0e7ff;color:#3730a3;"><i class="fas fa-half-day fa-adjust"></i> نیم‌روز: <?= $todaySummary['half_day'] ?></span>
    <span class="pill" style="background:#fee2e2;color:#991b1b;"><i class="fas fa-user-times"></i> غایب: <?= $todaySummary['absent'] ?></span>
    <span class="pill" style="background:var(--gray-100);color:var(--gray-600);"><i class="fas fa-question"></i> بدون ثبت: <?= $noStatusCount ?></span>
</div>

<!-- ثبت سریع امروز -->
<div class="box">
    <h3><i class="fas fa-bolt"></i> ثبت سریع امروز — <?= jdate('Y/m/d', strtotime($today)) ?></h3>
    <p style="color:var(--gray-500);font-size:0.8rem;margin:0 0 0.8rem;">کافی است برای هر کارمند وضعیت امروز را انتخاب کنید. دکمه‌های «ورود/خروج» زمان دقیق را ثبت می‌کنند.</p>
    <?php if (empty($activeEmployees)): ?>
        <p style="color:var(--gray-500);">هنوز کارمندی ثبت نشده است. ابتدا از بخش <a href="<?= BASE_URL ?>/admin/employees.php">مدیریت کارکنان</a> کارمند اضافه کنید.</p>
    <?php else: ?>
    <div class="att-grid">
        <?php foreach ($activeEmployees as $emp): ?>
            <?php
                $empId = (int)($emp['employee_id'] ?? $emp['id'] ?? 0);
                $fullName = htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']);
                $rec = $todayByEmployee[$empId] ?? null;
                $recStatus = $rec['status'] ?? null;
                $hours = $rec ? attendanceWorkedHours($rec['check_in'], $rec['check_out']) : null;
            ?>
            <div class="att-card" data-att-card="<?= $empId ?>">
                <div class="att-card-head">
                    <div class="att-avatar"><?= mb_substr($emp['first_name'], 0, 1) ?></div>
                    <div style="flex:1;min-width:0;">
                        <strong><?= $fullName ?></strong>
                        <small><?= $rec ? 'ثبت‌شده: ' . substr($rec['check_in'] ?? '', 0, 5) . ($rec['check_out'] ? ' تا ' . substr($rec['check_out'], 0, 5) : ' تاکنون') : 'برای امروز ثبت نشده' ?></small>
                    </div>
                    <span data-att-badge><?= $rec ? attBadge($recStatus, $statusMeta) : '' ?></span>
                </div>
                <div class="att-status-chips">
                    <?php foreach ($statusMeta as $stKey => $m): ?>
                        <button type="button" class="att-chip<?= $recStatus === $stKey ? ' active' : '' ?>"
                                style="<?= $recStatus === $stKey ? 'background:' . $m['bg'] . ';color:' . $m['fg'] . ';' : '' ?>"
                                data-emp="<?= $empId ?>" data-status="<?= $stKey ?>"><?= $m['label'] ?></button>
                    <?php endforeach; ?>
                </div>
                <div class="att-times">
                    <span><?= $hours !== null ? 'کارکرد: ' . $hours . ' ساعت' : ($rec ? 'کارکرد: —' : '—') ?></span>
                    <span class="io-btns">
                        <button type="button" class="att-mini-btn" style="background:var(--success-light);color:#047857;" data-io="check_in" data-emp="<?= $empId ?>"><i class="fas fa-right-to-bracket"></i> ورود</button>
                        <button type="button" class="att-mini-btn" style="background:var(--danger-light);color:#b91c1c;" data-io="check_out" data-emp="<?= $empId ?>"><i class="fas fa-right-from-bracket"></i> خروج</button>
                    </span>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<!-- سابقه و گزارش -->
<div class="box">
    <h3><i class="fas fa-clock-rotate-left"></i> سابقه حضور و غیاب</h3>
    <form method="get" class="form-inline" style="flex-wrap:wrap;gap:8px;">
        <label>از تاریخ: <input type="date" name="from" value="<?= htmlspecialchars($from) ?>"></label>
        <label>تا تاریخ: <input type="date" name="to" value="<?= htmlspecialchars($to) ?>"></label>
        <label>کارمند:
            <select name="employee_id">
                <option value="">همه</option>
                <?php foreach ($activeEmployees as $emp): ?>
                    <option value="<?= (int)($emp['employee_id'] ?? $emp['id'] ?? 0) ?>" <?= $filterEmployee === (int)($emp['employee_id'] ?? $emp['id'] ?? 0) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <button type="submit" class="btn-primary">اعمال فیلتر</button>
        <a href="<?= BASE_URL ?>/admin/attendance.php" class="btn btn-outline btn-sm">همه رکوردها</a>
    </form>
</div>

<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th>کارمند</th>
                <th>تاریخ</th>
                <th>ورود</th>
                <th>خروج</th>
                <th>کارکرد</th>
                <th>وضعیت</th>
                <th>توضیحات</th>
                <th>عملیات</th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($records)): ?>
            <tr><td colspan="8" style="text-align:center;color:#94a3b8;padding:2rem;">رکوردی برای این فیلترها یافت نشد</td></tr>
        <?php else: ?>
            <?php foreach ($records as $rec): ?>
                <?php $hours = attendanceWorkedHours($rec['check_in'], $rec['check_out']); ?>
                <tr>
                    <td style="font-weight:600;"><?= htmlspecialchars($rec['first_name'] . ' ' . $rec['last_name']) ?></td>
                    <td style="font-size:0.85rem;"><?= jdate('Y/m/d', strtotime($rec['attendance_date'])) ?></td>
                    <td style="direction:ltr;"><?= $rec['check_in'] ? substr($rec['check_in'], 0, 5) : '—' ?></td>
                    <td style="direction:ltr;"><?= $rec['check_out'] ? substr($rec['check_out'], 0, 5) : '—' ?></td>
                    <td><?= $hours !== null ? $hours . ' ساعت' : '—' ?></td>
                    <td><?= attBadge($rec['status'], $statusMeta) ?></td>
                    <td><?= htmlspecialchars($rec['notes'] ?? '—') ?></td>
                    <td>
                        <button class="btn-sm btn-primary" onclick='openAttModal(<?= json_encode($rec, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>ویرایش</button>
                        <button class="btn-sm btn-danger" onclick="deleteAttendance(<?= (int)$rec['attendance_id'] ?>)">حذف</button>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- مودال ویرایش رکورد حضور -->
<div class="modal-overlay" id="editAttendanceModal">
    <div class="modal-box">
        <h3><i class="fas fa-calendar-pen"></i> ویرایش حضور — <span id="attEmployeeName"></span></h3>
        <form id="editAttendanceForm">
            <input type="hidden" id="attRecordId">
            <label>تاریخ<input type="date" id="attDate" disabled></label>
            <label>ساعت ورود<input type="time" id="attCheckIn"></label>
            <label>ساعت خروج<input type="time" id="attCheckOut"></label>
            <label>وضعیت
                <select id="attStatus">
                    <?php foreach (ATTENDANCE_STATUS_LABELS as $key => $label): ?>
                        <option value="<?= $key ?>"><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>توضیحات<input type="text" id="attNotes"></label>
            <div class="modal-btns">
                <button type="submit" class="btn-confirm">ذخیره</button>
                <button type="button" class="btn-close" onclick="closeModal('editAttendanceModal')">انصراف</button>
            </div>
        </form>
    </div>
</div>

<script>
jQueryReady(function($) {
    function notify(msg, type) {
        if (typeof showToast === 'function') showToast(msg, type || 'info');
        else alert(msg);
    }

    function postAttendance(data) {
        return $.ajax({
            url: '<?= BASE_URL ?>/api_attendance.php',
            method: 'POST',
            contentType: 'application/json',
            dataType: 'json',
            data: JSON.stringify(data),
            beforeSend: function(xhr) {
                xhr.setRequestHeader('X-CSRF-Token', window.CSRF_TOKEN || '');
            }
        });
    }

    // ---- ثبت سریع وضعیت ----
    $('.att-chip').on('click', function() {
        var $btn = $(this);
        var empId = $btn.data('emp');
        var status = $btn.data('status');
        var $card = $btn.closest('.att-card');
        postAttendance({ action: 'set_status', employee_id: empId, attendance_date: '<?= $today ?>', status: status })
            .done(function(json) {
                if (json.ok) {
                    var colors = { present: ['#d1fae5', '#065f46'], late: ['#fef3c7', '#92400e'], leave: ['#ede9fe', '#5b21b6'], half_day: ['#e0e7ff', '#3730a3'], absent: ['#fee2e2', '#991b1b'] };
                    var labels = { present: 'حاضر', late: 'تأخیر', leave: 'مرخصی', half_day: 'نیم‌روز', absent: 'غایب' };
                    var c = colors[status] || ['', ''];
                    $card.find('.att-chip').removeClass('active').removeAttr('style');
                    $btn.addClass('active').css({ background: c[0], color: c[1] });
                    $card.find('[data-att-badge]').html('<span style="background:' + c[0] + ';color:' + c[1] + ';padding:3px 10px;border-radius:12px;font-size:0.75rem;font-weight:700;">' + labels[status] + '</span>');
                    notify('وضعیت ثبت شد', 'success');
                } else {
                    notify(json.msg || 'خطا در ثبت وضعیت', 'error');
                }
            })
            .fail(function() { notify('خطای ارتباط با سرور', 'error'); });
    });

    // ---- ورود / خروج سریع ----
    $('.att-mini-btn[data-io]').on('click', function() {
        var $btn = $(this);
        postAttendance({ action: $btn.data('io'), employee_id: $btn.data('emp') })
            .done(function(json) {
                notify(json.msg || '', json.ok ? 'success' : 'error');
                if (json.ok) setTimeout(function() { location.reload(); }, 600);
            })
            .fail(function() { notify('خطای ارتباط با سرور', 'error'); });
    });

    // ---- ویرایش رکورد ----
    $('#editAttendanceForm').on('submit', function(e) {
        e.preventDefault();
        const data = {
            action: 'update',
            id: parseInt($('#attRecordId').val(), 10),
            check_in: $('#attCheckIn').val() || null,
            check_out: $('#attCheckOut').val() || null,
            status: $('#attStatus').val(),
            notes: $('#attNotes').val() || null
        };
        postAttendance(data).done(function(json) {
            if (json.ok) location.reload();
            else notify(json.msg || 'خطا', 'error');
        }).fail(function() { notify('خطای ارتباط با سرور', 'error'); });
    });
});

function openAttModal(rec) {
    $('#attRecordId').val(rec.attendance_id);
    $('#attEmployeeName').text(rec.first_name + ' ' + rec.last_name);
    $('#attDate').val(rec.attendance_date);
    $('#attCheckIn').val(rec.check_in ? rec.check_in.substring(0, 5) : '');
    $('#attCheckOut').val(rec.check_out ? rec.check_out.substring(0, 5) : '');
    $('#attStatus').val(rec.status);
    $('#attNotes').val(rec.notes || '');
    $('#editAttendanceModal').show().addClass('active');
}

function deleteAttendance(id) {
    if (!confirm('آیا از حذف این رکورد حضور مطمئن هستید؟')) return;
    jQueryReady(function($) {
        $.ajax({
            url: '<?= BASE_URL ?>/api_attendance.php',
            method: 'POST',
            contentType: 'application/json',
            dataType: 'json',
            data: JSON.stringify({ action: 'delete', id: id }),
            beforeSend: function(xhr) { xhr.setRequestHeader('X-CSRF-Token', window.CSRF_TOKEN || ''); }
        }).done(function(json) {
            if (json.ok) location.reload();
            else alert('خطا: ' + (json.msg || ''));
        });
    });
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
