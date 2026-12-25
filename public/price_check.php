<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../controllers/car_controller.php';
require_once __DIR__ . '/../controllers/visit_controller.php';
$page_title = 'استعلام قیمت';
require_once __DIR__ . '/../includes/header.php';

$services = $pdo->query('SELECT * FROM services WHERE is_active=1 ORDER BY category, service_name')->fetchAll();
$groups = $pdo->query('SELECT * FROM vehicle_type_groups WHERE is_active=1 ORDER BY sort_order')->fetchAll();
$tiers = getAllTiers();
$models = $pdo->query('SELECT name, type_group FROM vehicle_models WHERE is_active=1 ORDER BY name')->fetchAll();
?>

<div class="page-header">
    <h2><i class="fas fa-magnifying-glass"></i> استعلام قیمت خدمات</h2>
</div>

<div class="box">
    <p style="color:var(--gray-500);margin-bottom:1rem;">نام مدل خودرو را وارد کنید. اگر مدل در سیستم ثبت باشد، قیمت‌ها خودکار نمایش داده می‌شود. در غیر این صورت می‌توانید گروه خودرو و تیپ را انتخاب کنید.</p>
    <div class="form-row">
        <div class="form-col">
            <label>مدل خودرو:</label>
            <input type="text" id="price_model_input" list="price_model_list" placeholder="نام خودرو را تایپ کنید..." style="width:100%;padding:10px;font-size:1rem;" autocomplete="off">
            <datalist id="price_model_list">
                <?php foreach ($models as $m): ?>
                    <option value="<?= htmlspecialchars($m['name']) ?>">
                <?php endforeach; ?>
            </datalist>
        </div>
    </div>

    <div id="manual_select" style="display:none;margin-top:1rem;background:var(--warning-light);border:1px solid rgba(251,191,36,.35);border-radius:12px;padding:1rem;">
        <p style="color:#fbbf24;font-weight:600;margin-bottom:0.8rem;"><i class="fas fa-triangle-exclamation"></i> این مدل در سیستم ثبت نشده. گروه خودرو و تیپ را انتخاب کنید:</p>
        <div class="form-row">
            <div class="form-col">
                <label>گروه خودرو:</label>
                <select id="manual_group" style="width:100%;padding:8px;border-radius:8px;border:1px solid #d1d5db;">
                    <?php foreach ($groups as $g): ?>
                        <option value="<?= $g['type_group'] ?>"><?= htmlspecialchars($g['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-col">
                <label>تیپ خودرو:</label>
                <select id="manual_tier" style="width:100%;padding:8px;border-radius:8px;border:1px solid #d1d5db;">
                    <option value="">بدون تیپ</option>
                    <?php foreach ($tiers as $t): ?>
                        <option value="<?= $t['tier_id'] ?>"><?= htmlspecialchars($t['name']) ?> (×<?= $t['multiplier'] ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div style="display:flex;gap:8px;margin-top:0.5rem;flex-wrap:wrap;">
            <button id="manual_calc_btn" class="btn-primary">محاسبه قیمت</button>
            <button id="save_model_btn" class="btn-secondary" style="background:var(--success-light);border:1px solid rgba(52,211,153,.35);color:#34d399;"><i class="fas fa-plus-circle"></i> افزودن به دیتابیس</button>
        </div>
        <div id="save_model_msg" style="margin-top:0.5rem;"></div>
    </div>

    <div id="price_result" style="margin-top:1.5rem;"></div>
</div>

<script>
jQueryReady(function($) {
    var $input = $('#price_model_input');
    var $resultDiv = $('#price_result');
    var $manualDiv = $('#manual_select');
    var $manualCalcBtn = $('#manual_calc_btn');
    var debounceTimer = null;
    var foundModel = false;

    var groups = <?= json_encode($groups) ?>;
    var groupMap = {};
    groups.forEach(function(g) { groupMap[g.type_group] = g.title; });

    var tiers = <?= json_encode($tiers) ?>;
    var tierMap = {};
    tiers.forEach(function(t) { tierMap[t.tier_id] = t; });

    function showPrices(json, modelVal) {
        var groupName = groupMap[json.type_group] || json.type_group;
        var matchedLabel = (json.matched_name && json.matched_name !== modelVal) ? ' <span style="color:var(--gray-500);font-size:0.85em;">(' + json.matched_name + ')</span>' : '';

        var html = '<div style="background:var(--success-light);border:1px solid #bbf7d0;border-radius:12px;padding:1rem;margin-bottom:1rem;">';
        html += '<strong><i class="fas fa-car"></i> گروه خودرو:</strong> ' + groupName + matchedLabel;
        if (json.tier_id && tierMap[json.tier_id]) {
            var t = tierMap[json.tier_id];
            html += ' &mdash; <strong><i class="fas fa-layer-group"></i> تیپ:</strong> ' + t.name + ' <span style="color:var(--gray-500);">(×' + t.multiplier + ')</span>';
        }
        html += '</div>';

        if (!json.tier_id) {
            html += '<div style="background:var(--warning-light);border:1px solid rgba(251,191,36,.35);border-radius:10px;padding:0.8rem;margin-bottom:1rem;display:flex;align-items:center;gap:0.8rem;flex-wrap:wrap;">';
            html += '<span style="font-weight:600;color:#fbbf24;"><i class="fas fa-layer-group"></i> تیپ خودرو را انتخاب کنید:</span>';
            html += '<select id="dynamic_tier_select" style="padding:6px 12px;border-radius:8px;border:1px solid #d1d5db;font-size:0.9rem;">';
            html += '<option value="">بدون تیپ</option>';
            tiers.forEach(function(t) {
                html += '<option value="' + t.tier_id + '">' + t.name + ' (×' + t.multiplier + ')</option>';
            });
            html += '</select>';
            html += '</div>';
        }

        html += '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:12px;">';
        json.prices.forEach(function(p) {
            var priceFormatted = Number(p.price).toLocaleString('fa-IR');
            html += '<div style="background:var(--surface);border:1px solid var(--border);border-radius:10px;padding:12px;display:flex;justify-content:space-between;align-items:center;">';
            html += '<span style="font-weight:600;color:var(--gray-800);">' + p.service_name + '</span>';
            html += '<span style="font-weight:800;color:#059669;font-size:1.1rem;">' + priceFormatted + ' <small style="color:#94a3b8;font-weight:400;">تومان</small></span>';
            html += '</div>';
        });
        html += '</div>';

        $resultDiv.html(html);

        var $tierSelect = $('#dynamic_tier_select');
        if ($tierSelect.length) {
            $tierSelect.on('change', function() {
                var selectedTier = this.value;
                var currentModel = $input.val().trim();
                $.getJSON('<?= BASE_URL ?>/api_get_model_pricing.php', { model: currentModel, tier_id: selectedTier })
                    .done(function(json) {
                        if (json.ok && json.found) {
                            showPrices(json, currentModel);
                        }
                    });
            });
        }
    }

    var $saveModelBtn = $('#save_model_btn');
    var $saveMsg = $('#save_model_msg');
    var $modelList = $('#price_model_list');

    $saveModelBtn.on('click', function() {
        var modelVal = $input.val().trim();
        var groupVal = $('#manual_group').val();
        var tierVal = $('#manual_tier').val();

        if (!modelVal) {
            $saveMsg.html('<div class="alert error">نام مدل را وارد کنید.</div>');
            return;
        }

        $saveModelBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> در حال ذخیره...');

        $.ajax({
            url: '<?= BASE_URL ?>/api_add_vehicle_model.php',
            method: 'POST',
            contentType: 'application/json',
            dataType: 'json',
            data: JSON.stringify({name: modelVal, type_group: groupVal, tier_id: tierVal || null}),
            beforeSend: function(xhr) {
                xhr.setRequestHeader('X-CSRF-Token', window.CSRF_TOKEN || '');
            }
        })
        .done(function(json) {
            $saveModelBtn.prop('disabled', false).html('<i class="fas fa-plus-circle"></i> افزودن به دیتابیس');
            if (json.ok) {
                $saveMsg.html('<div class="alert success"><i class="fas fa-check-circle"></i> ' + json.msg + '</div>');
                $('<option>').val(modelVal).appendTo($modelList);
                $input.val(modelVal).trigger('input');
            } else {
                $saveMsg.html('<div class="alert error"><i class="fas fa-times-circle"></i> ' + json.msg + '</div>');
            }
        })
        .fail(function() {
            $saveModelBtn.prop('disabled', false).html('<i class="fas fa-plus-circle"></i> افزودن به دیتابیس');
            $saveMsg.html('<div class="alert error">خطا در ارتباط با سرور.</div>');
        });
    });

    $input.on('input', function() {
        var val = $(this).val().trim();
        clearTimeout(debounceTimer);
        if (val.length < 1) { $resultDiv.empty(); $manualDiv.hide(); $saveMsg.empty(); foundModel = false; return; }

        debounceTimer = setTimeout(function() {
            $.getJSON('<?= BASE_URL ?>/api_get_model_pricing.php', { model: val })
                .done(function(json) {
                    if (json.ok && json.found) {
                        foundModel = true;
                        $manualDiv.hide();
                        showPrices(json, val);
                    } else if (json.ok && !json.found) {
                        foundModel = false;
                        $manualDiv.show();
                        $resultDiv.html('<div class="alert info"><i class="fas fa-info-circle"></i> مدل «' + val + '» در سیستم ثبت نشده. گروه و تیپ را انتخاب کنید.</div>');
                    } else {
                        $resultDiv.html('<div class="alert error">خطا در دریافت اطلاعات.</div>');
                    }
                })
                .fail(function() {
                    $resultDiv.html('<div class="alert error">خطا در ارتباط با سرور.</div>');
                });
        }, 300);
    });

    $manualCalcBtn.on('click', function() {
        var modelVal = $input.val().trim();
        var groupVal = $('#manual_group').val();
        var tierVal = $('#manual_tier').val();

        $.getJSON('<?= BASE_URL ?>/api_get_model_pricing.php', { model: modelVal, type_group: groupVal, tier_id: tierVal })
            .done(function(json) {
                if (json.ok && json.prices && json.prices.length > 0) {
                    showPrices(json, modelVal);
                } else {
                    $resultDiv.html('<div class="alert error">خطا در محاسبه قیمت.</div>');
                }
            })
            .fail(function() {
                $resultDiv.html('<div class="alert error">خطا در ارتباط با سرور.</div>');
            });
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
