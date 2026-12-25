# Add Service During Visit + Split Payment Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use compose:subagent (recommended) or compose:execute to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Allow operators to add services to an ongoing visit and support split payments (wallet + other method).

**Architecture:** New API actions `add_service` and `pay_split` in `api_queue.php`. Enhanced queue card UI with "+" button and split payment modal.

**Tech Stack:** PHP, MySQL, vanilla JavaScript

## Global Constraints
- Follow existing code patterns (PDO, JSON API, inline JS in queue.php)
- No new libraries or frameworks
- Persian UI text throughout
- Tests via existing test suite in `tests/`

---

### Task 1: Add `add_service` API Action

**Covers:** [S1]

**Files:**
- Modify: `C:\xampp\htdocs\carwash\public\api_queue.php:55-74`

**Interfaces:**
- Consumes: `getVisitById()`, `getServicePrice()` from `visit_controller.php`
- Produces: JSON `{ok, msg, new_total}` on success

- [ ] **Step 1: Add `add_service` to allowed actions**

In `api_queue.php`, add `'add_service'` to the `$operatorActions` array (line 30):

```php
$operatorActions = ['pay', 'add_service', 'edit_service', 'edit_visit', 'delete', 'to_waiting', 'to_in_progress', 'to_ready', 'to_delivered', 'to_canceled'];
```

- [ ] **Step 2: Implement `add_service` handler**

Add after the `edit_visit` elseif block (before `delete`), around line 117:

```php
} elseif ($action === 'add_service') {
    $service_ids = $input['service_ids'] ?? [];
    if (empty($service_ids)) {
        echo json_encode(['ok' => false, 'msg' => 'حداقل یک سرویس انتخاب کنید']);
        exit;
    }
    $visit = getVisitById($visit_id);
    if (!$visit) {
        echo json_encode(['ok' => false, 'msg' => 'مراجعه یافت نشد']);
        exit;
    }
    $visitTypeGroup = $visit['type_group'] ?? 'passenger_domestic';
    $visitTierId = $visit['tier_id'] ?? null;
    $added_cost = 0;
    foreach ($service_ids as $sid) {
        $sid = (int)$sid;
        $stmtS = $pdo->prepare('SELECT service_name FROM services WHERE service_id = ?');
        $stmtS->execute([$sid]);
        $name = $stmtS->fetchColumn();
        if ($name) {
            $price = getServicePrice($name, $visitTypeGroup, $visitTierId);
            $pdo->prepare('INSERT INTO visit_services (visit_id, service_id, final_price) VALUES (?, ?, ?)')
                 ->execute([$visit_id, $sid, $price]);
            $added_cost += $price;
        }
    }
    $new_total = (int)$visit['total_cost'] + $added_cost;
    $pdo->prepare('UPDATE car_visits SET total_cost = ? WHERE visit_id = ?')->execute([$new_total, $visit_id]);
    echo json_encode(['ok' => true, 'msg' => 'سرویس اضافه شد', 'new_total' => $new_total]);
```

- [ ] **Step 3: Run existing tests**

```bash
"C:\xampp\php\php.exe" "C:\xampp\htdocs\carwash\tests\test_visit_controller.php"
```

Expected: All tests pass.

---

### Task 2: Add `pay_split` API Action

**Covers:** [S2]

**Files:**
- Modify: `C:\xampp\htdocs\carwash\public\api_queue.php:55-60`

**Interfaces:**
- Consumes: `addVisitPayment()` from `visit_controller.php`
- Produces: JSON `{ok, msg}` on success

- [ ] **Step 1: Add `pay_split` to allowed actions**

In `api_queue.php`, add `'pay_split'` to `$operatorActions`:

```php
$operatorActions = ['pay', 'pay_split', 'add_service', 'edit_service', 'edit_visit', 'delete', 'to_waiting', 'to_in_progress', 'to_ready', 'to_delivered', 'to_canceled'];
```

- [ ] **Step 2: Implement `pay_split` handler**

Add after the existing `pay` handler (line 60):

```php
} elseif ($action === 'pay_split') {
    $wallet_amount = isset($input['wallet_amount']) ? (int)$input['wallet_amount'] : 0;
    $paid_amount = isset($input['paid_amount']) ? (int)$input['paid_amount'] : 0;
    $payment_method = $input['payment_method'] ?? 'cash';
    $reference_number = $input['reference_number'] ?? null;
    $ok = true;
    $msg = '';
    if ($wallet_amount > 0) {
        $ok = addVisitPayment($visit_id, $wallet_amount, 'wallet');
        if (!$ok) {
            $msg = 'موجودی کیف پول کافی نیست';
        }
    }
    if ($ok && $paid_amount > 0) {
        $ok = addVisitPayment($visit_id, $paid_amount, $payment_method, $reference_number);
        if (!$ok) {
            $msg = 'خطا در ثبت پرداخت';
        }
    }
    if ($ok) {
        $msg = 'پرداخت ثبت شد';
    }
    echo json_encode(['ok' => $ok, 'msg' => $msg ?: 'خطا در ثبت پرداخت']);
```

- [ ] **Step 3: Run existing tests**

```bash
"C:\xampp\php\php.exe" "C:\xampp\htdocs\carwash\tests\test_visit_controller.php"
```

Expected: All tests pass.

---

### Task 3: Add "+" Button to Queue Cards

**Covers:** [S4]

**Files:**
- Modify: `C:\xampp\htdocs\carwash\public\queue.php:291-311` (cardHtml function)
- Modify: `C:\xampp\htdocs\carwash\public\queue.php:342-360` (click handler)

**Interfaces:**
- Consumes: `QUEUE_DATA` (visit objects with `visit_id`, `status`)
- Produces: Opens add-service modal on click

- [ ] **Step 1: Add "+" button to card actions**

In `queue.php`, in the `cardHtml` function, add after the edit button (line 298):

```javascript
actions += `<button class="btn-edit" data-action="add_service" data-id="${v.visit_id}" draggable="false" style="background:#fef3c7;color:#92400e;"><i class="fas fa-plus"></i></button>`;
```

- [ ] **Step 2: Add click handler for add_service**

In the event delegation handler (around line 353), add:

```javascript
else if (action === 'add_service') openAddServiceModal(id);
```

- [ ] **Step 3: Verify button renders**

Open `queue.php` in browser, confirm "+" button appears on each card.

---

### Task 4: Add Service Modal UI

**Covers:** [S1, S4]

**Files:**
- Modify: `C:\xampp\htdocs\carwash\public\queue.php:216-225` (after detail modal HTML)
- Modify: `C:\xampp\htdocs\carwash\public\queue.php:413-445` (after openDetail function)

**Interfaces:**
- Consumes: `ALL_SERVICES` array, `QUEUE_DATA` for visit info
- Produces: Calls `add_service` API on submit

- [ ] **Step 1: Add modal HTML**

Add after the detail modal `</div>` (line 225):

```html
<!-- Add Service Modal -->
<div class="modal-overlay" id="addServiceModal">
    <div class="modal-box" style="max-width:500px;">
        <h3><i class="fas fa-plus-circle"></i> افزودن سرویس — مراجعه <span id="asmVisitId"></span></h3>
        <div id="asmInfo" style="margin-bottom:0.8rem;font-size:0.85rem;color:#475569;"></div>
        <div id="asmServices" style="max-height:40vh;overflow-y:auto;"></div>
        <div style="background:#f0fdf4;padding:8px 12px;border-radius:8px;margin-top:0.8rem;font-weight:600;color:#166534;">
            مبلغ سرویس‌های جدید: <span id="asmTotal">0</span> تومان
        </div>
        <div class="modal-btns" style="margin-top:1rem;">
            <button class="btn-confirm" id="asmSubmit">افزودن سرویس</button>
            <button class="btn-close" onclick="closeModal('addServiceModal')">انصراف</button>
        </div>
    </div>
</div>
```

- [ ] **Step 2: Add openAddServiceModal JavaScript function**

Add after the `openDetail` function (around line 445):

```javascript
function openAddServiceModal(id) {
    const modal = document.getElementById('addServiceModal');
    const v = QUEUE_DATA.find(x => x.visit_id == id);
    if (!v) return;
    document.getElementById('asmVisitId').textContent = id;
    document.getElementById('asmInfo').innerHTML = `<strong>${esc(v.plate_number||'')}</strong> — ${esc(v.model||'')} | گروه: ${esc(v.type_group||'')}`;
    
    const currentServices = (v.services_list || '').split(' + ').map(s => s.trim());
    let html = '<div style="display:flex;flex-wrap:wrap;gap:6px;">';
    ALL_SERVICES.forEach(s => {
        const alreadyAdded = currentServices.includes(s.service_name);
        html += `<label style="display:flex;align-items:center;gap:4px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:4px 10px;font-size:0.8rem;cursor:${alreadyAdded ? 'not-allowed' : 'pointer'};opacity:${alreadyAdded ? '0.5' : '1'};">
            <input type="checkbox" name="asm_srv[]" value="${s.service_id}" data-name="${esc(s.service_name)}" ${alreadyAdded ? 'disabled' : ''}> ${esc(s.service_name)}
        </label>`;
    });
    html += '</div>';
    document.getElementById('asmServices').innerHTML = html;

    // Fetch prices
    fetch(`<?= BASE_URL ?>/api_get_model_pricing.php?model=${encodeURIComponent(v.model||'')}&tier_id=${v.tier_id||''}`)
        .then(r => r.json()).then(pr => {
            if (!pr.ok || !pr.found) return;
            const priceMap = {};
            pr.prices.forEach(p => priceMap[p.service_name] = p.price);
            document.querySelectorAll('#asmServices input[type=checkbox]:not(:disabled)').forEach(cb => {
                cb.addEventListener('change', () => {
                    let total = 0;
                    document.querySelectorAll('#asmServices input[type=checkbox]:checked').forEach(c => {
                        total += priceMap[c.dataset.name] || 0;
                    });
                    document.getElementById('asmTotal').textContent = total.toLocaleString('fa-IR');
                });
            });
        });

    document.getElementById('asmSubmit').onclick = function() {
        const selected = Array.from(document.querySelectorAll('#asmServices input[type=checkbox]:checked')).map(cb => parseInt(cb.value));
        if (selected.length === 0) { alert('حداقل یک سرویس انتخاب کنید'); return; }
        fetch('<?= BASE_URL ?>/api_queue.php', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ visit_id: id, action: 'add_service', service_ids: selected })
        }).then(r => r.json()).then(json => {
            if (json.ok) { closeModal('addServiceModal'); loadData(); }
            else alert('خطا: ' + (json.msg || ''));
        }).catch(() => alert('خطا در ارتباط'));
    };

    modal.style.display = '';
    modal.classList.add('active');
}
```

- [ ] **Step 3: Test add service flow**

Open queue, click "+" on a card, select services, confirm. Verify total updates.

---

### Task 5: Enhanced Payment Modal with Wallet Split

**Covers:** [S2, S4]

**Files:**
- Modify: `C:\xampp\htdocs\carwash\public\queue.php:191-214` (payment modal HTML)
- Modify: `C:\xampp\htdocs\carwash\public\queue.php:544-558` (pay form handler)

**Interfaces:**
- Consumes: `QUEUE_DATA` for wallet_balance, `addVisitPayment()` API
- Produces: Split payments via `pay_split` API

- [ ] **Step 1: Replace payment modal HTML**

Replace the payment modal (lines 192-214) with:

```html
<!-- Payment Modal -->
<div class="modal-overlay" id="payModal">
    <div class="modal-box">
        <h3><i class="fas fa-credit-card"></i> ثبت پرداخت — مراجعه <span id="pmVisitId"></span></h3>
        <div style="margin:0 0 12px;font-size:0.85rem;color:#475569;">
            <div>مبلغ فاکتور: <strong id="pmTotalCost"></strong> تومان</div>
            <div>پرداخت شده: <strong id="pmPaidAmount" style="color:#16a34a;"></strong> تومان</div>
            <div style="font-weight:700;color:#dc2626;">باقی‌مانده: <strong id="pmRemaining"></strong> تومان</div>
        </div>
        <form id="payForm">
            <input type="hidden" id="pmId">
            <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:10px;margin-bottom:10px;">
                <label style="font-weight:600;color:#166534;display:block;margin-bottom:4px;"><i class="fas fa-wallet"></i> کیف پول مشتری: <span id="pmWalletBalance"></span> تومان</label>
                <input type="number" id="pmWalletAmount" min="0" step="1000" placeholder="مبلغ کسر از کیف پول" style="width:100%;">
            </div>
            <label>مبلغ پرداختی (تومان)<input type="number" id="pmAmount" required></label>
            <label>روش پرداخت
                <select id="pmMethod" required>
                    <option value="POS">کارتخوان</option>
                    <option value="cash">نقدی</option>
                    <option value="C2C">کارت به کارت</option>
                </select>
            </label>
            <label>شماره پیگیری<input type="text" id="pmRef" placeholder="اختیاری"></label>
            <div class="modal-btns">
                <button type="submit" class="btn-confirm">ثبت پرداخت</button>
                <button type="button" class="btn-close" onclick="closeModal('payModal')">انصراف</button>
            </div>
        </form>
    </div>
</div>
```

- [ ] **Step 2: Update openPayModal function**

Replace the existing `openPayModal` function (lines 403-411):

```javascript
function openPayModal(id, cost) {
    const v = QUEUE_DATA.find(x => x.visit_id == id);
    const paid = v ? Number(v.paid_amount || 0) : 0;
    const remaining = Math.max(0, Number(cost) - paid);
    const wallet = v ? Number(v.wallet_balance || 0) : 0;
    
    document.getElementById('pmId').value = id;
    document.getElementById('pmVisitId').textContent = id;
    document.getElementById('pmTotalCost').textContent = Number(cost).toLocaleString('fa-IR');
    document.getElementById('pmPaidAmount').textContent = paid.toLocaleString('fa-IR');
    document.getElementById('pmRemaining').textContent = remaining.toLocaleString('fa-IR');
    document.getElementById('pmWalletBalance').textContent = wallet.toLocaleString('fa-IR');
    document.getElementById('pmWalletAmount').value = Math.min(wallet, remaining);
    document.getElementById('pmWalletAmount').max = Math.min(wallet, remaining);
    document.getElementById('pmAmount').value = Math.max(0, remaining - Math.min(wallet, remaining));
    
    var el = document.getElementById('payModal');
    el.style.display = '';
    el.classList.add('active');
}
```

- [ ] **Step 3: Update pay form submit handler**

Replace the existing `payForm` submit handler (lines 545-558):

```javascript
document.getElementById('payForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const id = parseInt(document.getElementById('pmId').value);
    const walletAmount = parseInt(document.getElementById('pmWalletAmount').value) || 0;
    const amount = parseInt(document.getElementById('pmAmount').value) || 0;
    const method = document.getElementById('pmMethod').value;
    const ref = document.getElementById('pmRef').value;
    
    if (walletAmount === 0 && amount === 0) {
        alert('مبلغ پرداختی را وارد کنید');
        return;
    }
    
    fetch('<?= BASE_URL ?>/api_queue.php', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            visit_id: id,
            action: 'pay_split',
            wallet_amount: walletAmount,
            paid_amount: amount,
            payment_method: method,
            reference_number: ref || null
        })
    }).then(r => r.json()).then(json => {
        if (json.ok) { closeModal('payModal'); loadData(); }
        else alert('خطا: ' + (json.msg || ''));
    }).catch(() => alert('خطا در ارتباط'));
});
```

- [ ] **Step 4: Test split payment flow**

Open queue, click pay on a card, verify wallet balance shown, split payment works.

---

### Task 6: Run Full Test Suite

**Covers:** All

**Files:**
- Test: `C:\xampp\htdocs\carwash\tests\test_visit_controller.php`

- [ ] **Step 1: Run all tests**

```bash
"C:\xampp\php\php.exe" "C:\xampp\htdocs\carwash\tests\test_visit_controller.php"
"C:\xampp\php\php.exe" "C:\xampp\htdocs\carwash\tests\test_settlement_controller.php"
```

Expected: All tests pass (settlement test FK failures are pre-existing).

- [ ] **Step 2: Manual smoke test**

1. Open queue page
2. Click "+" on a card → add service modal opens
3. Select services → prices shown → click add
4. Verify total updated on card
5. Click pay → payment modal shows wallet balance
6. Enter wallet amount + other amount → submit
7. Verify payment recorded correctly
