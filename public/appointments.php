<?php
require_once __DIR__ . '/../includes/auth.php';
requireOperator();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/jdf.php';
require_once __DIR__ . '/../controllers/appointment_controller.php';
require_once __DIR__ . '/../controllers/car_controller.php';

$page_title = 'نوبتدهی';
require_once __DIR__ . '/../includes/header.php';

$selectedDate = normalize_date_input($_GET['date'] ?? date('Y-m-d'));
$appointments = getAppointments($selectedDate);
$services = $pdo->query('SELECT service_id, service_name FROM services WHERE is_active = 1 ORDER BY service_name')->fetchAll();
$servicesMap = [];
foreach ($services as $s) { $servicesMap[$s['service_id']] = $s['service_name']; }
?>

<div class="page-header">
    <h2><i class="fas fa-calendar-check"></i> نوبتدهی</h2>
</div>

<div class="box">
    <form method="get" class="form-inline">
        <label>تاریخ:</label>
        <input type="date" name="date" value="<?= htmlspecialchars($selectedDate) ?>">
        <button type="submit" class="btn-primary">نمایش</button>
        <a href="?date=<?= date('Y-m-d') ?>" class="btn">امروز</a>
    </form>
</div>

<!-- فرم ثبت نوبت جدید -->
<div class="box">
    <h3><i class="fas fa-plus"></i> ثبت نوبت جدید</h3>
    <form id="apptForm" class="form-inline" style="flex-wrap:wrap;gap:10px;">
        <input type="hidden" id="apptAction" value="create">
        <input type="text" id="apptName" placeholder="نام مشتری" required style="min-width:120px;">
        <input type="text" id="apptPhone" placeholder="تلفن" style="min-width:100px;">
        <input type="text" id="apptPlate" placeholder="پلاک" style="min-width:100px;">
        <input type="date" id="apptDate" value="<?= htmlspecialchars($selectedDate) ?>" required>
        <input type="time" id="apptTime" required>
        <select id="apptLane">
            <option value="1">لاین ۱</option>
            <option value="2">لاین ۲</option>
            <option value="3">لاین ۳</option>
        </select>
        <select id="apptService">
            <option value="">— سرویس (اختیاری) —</option>
            <?php foreach ($services as $s): ?>
                <option value="<?= (int)$s['service_id'] ?>"><?= htmlspecialchars($s['service_name']) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn-success"><i class="fas fa-check"></i> ثبت نوبت</button>
    </form>
</div>

<!-- لیست نوبتها -->
<div class="box">
    <h3><i class="fas fa-list"></i> نوبتهای <?= jdate('Y/m/d', strtotime($selectedDate)) ?></h3>
    <?php if (empty($appointments)): ?>
        <p style="text-align:center;color:#94a3b8;padding:2rem;">نوبتی برای این تاریخ ثبت نشده است.</p>
    <?php else: ?>
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>ساعت</th>
                        <th>نام</th>
                        <th>تلفن</th>
                        <th>پلاک</th>
                        <th>سرویس</th>
                        <th>لاین</th>
                        <th>وضعیت</th>
                        <th>عملیات</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($appointments as $appt):
                    $svcNames = [];
                    if (!empty($appt['service_ids_arr'])) {
                        foreach ($appt['service_ids_arr'] as $sid) {
                            if (isset($servicesMap[$sid])) $svcNames[] = $servicesMap[$sid];
                        }
                    }
                ?>
                    <tr>
                        <td style="font-weight:700;"><?= $appt['appointment_time_fmt'] ?></td>
                        <td><?= htmlspecialchars($appt['customer_name'] ?? '—') ?></td>
                        <td dir="ltr" style="text-align:right;"><?= htmlspecialchars($appt['phone'] ?? '—') ?></td>
                        <td><?= htmlspecialchars($appt['plate_number'] ?? '—') ?></td>
                        <td><?= $svcNames ? htmlspecialchars(implode('، ', $svcNames)) : '<span style="color:#94a3b8;">—</span>' ?></td>
                        <td><?= (int)$appt['lane'] ?></td>
                        <td>
                            <?php
                            $statusColors = ['pending' => '#f59e0b', 'confirmed' => '#3b82f6', 'arrived' => '#22c55e', 'canceled' => '#dc2626'];
                            $statusLabels = ['pending' => 'در انتظار', 'confirmed' => 'تأیید شده', 'arrived' => 'مراجعه کرده', 'canceled' => 'لغو شده'];
                            $sc = $statusColors[$appt['status']] ?? '#94a3b8';
                            ?>
                            <span style="background:<?= $sc ?>22;color:<?= $sc ?>;padding:2px 10px;border-radius:12px;font-size:0.75rem;font-weight:600;">
                                <?= $statusLabels[$appt['status']] ?? $appt['status'] ?>
                            </span>
                        </td>
                        <td style="white-space:nowrap;">
                            <?php if ($appt['status'] === 'pending'): ?>
                                <button class="btn-sm btn-primary" onclick="appointmentAction(<?= $appt['appointment_id'] ?>,'confirmed')">تأیید</button>
                            <?php endif; ?>
                            <?php if (in_array($appt['status'], ['pending','confirmed'])): ?>
                                <?php
                                $admitUrl = BASE_URL . '/reception.php?tab=fast&appointment_id=' . (int)$appt['appointment_id'];
                                if (!empty($appt['plate_number'])) {
                                    $admitUrl .= '&plate=' . urlencode($appt['plate_number']);
                                }
                                ?>
                                <a class="btn-sm btn-success" href="<?= htmlspecialchars($admitUrl) ?>">پذیرش</a>
                                <button class="btn-sm btn-warning" onclick="appointmentAction(<?= $appt['appointment_id'] ?>,'arrived')">مراجعه</button>
                                <button class="btn-sm btn-danger" onclick="appointmentAction(<?= $appt['appointment_id'] ?>,'canceled')">لغو</button>
                            <?php endif; ?>
                            <button class="btn-sm btn-danger" onclick="confirmDelete(<?= $appt['appointment_id'] ?>)"><i class="fas fa-trash"></i></button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<script>
jQueryReady(function($) {
    $('#apptForm').on('submit', function(e) {
        e.preventDefault();
        const serviceId = $('#apptService').val();
        const data = {
            action: 'create',
            customer_name: $('#apptName').val(),
            phone: $('#apptPhone').val(),
            plate_number: $('#apptPlate').val(),
            appointment_date: $('#apptDate').val(),
            appointment_time: $('#apptTime').val(),
            lane: parseInt($('#apptLane').val()),
            service_ids: serviceId ? [parseInt(serviceId)] : []
        };
        postAppointment(data).done(function(json) {
            if (json.ok) location.reload();
            else alert('خطا: ' + (json.msg || ''));
        }).fail(function() { alert('خطا در ارتباط'); });
    });
});

function postAppointment(data) {
    return $.ajax({
        url: '<?= BASE_URL ?>/api_appointments.php',
        method: 'POST',
        contentType: 'application/json',
        dataType: 'json',
        data: JSON.stringify(data),
        beforeSend: function(xhr) {
            xhr.setRequestHeader('X-CSRF-Token', window.CSRF_TOKEN || '');
        }
    });
}

function appointmentAction(id, status) {
    const labels = { confirmed: 'تأیید', arrived: 'مراجعه', canceled: 'لغو' };
    if (!confirm('آیا از ' + (labels[status] || status) + ' این نوبت مطمئنید؟')) return;
    postAppointment({ action: 'update_status', id: id, status: status })
        .done(function(json) {
            if (json.ok) location.reload();
            else alert('خطا: ' + (json.msg || ''));
        })
        .fail(function(xhr) {
            var msg = 'خطا در ارتباط با سرور';
            try { var r = JSON.parse(xhr.responseText); if (r && r.msg) msg = r.msg; } catch(e) {}
            alert(msg + ' (HTTP ' + xhr.status + ')');
        });
}

function confirmDelete(id) {
    if (!confirm('آیا از حذف دائمی این نوبت مطمئنید؟')) return;
    postAppointment({ action: 'delete', id: id })
        .done(function(json) {
            if (json.ok) location.reload();
            else alert('خطا: ' + (json.msg || ''));
        })
        .fail(function(xhr) {
            var msg = 'خطا در ارتباط با سرور';
            try { var r = JSON.parse(xhr.responseText); if (r && r.msg) msg = r.msg; } catch(e) {}
            alert(msg + ' (HTTP ' + xhr.status + ')');
        });
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
