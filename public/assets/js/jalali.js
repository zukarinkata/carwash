/* ============================================================
   Jalali (Shamsi) Datepicker — سبک، آفلاین، بدون وابستگی
   به‌جای تقویم میلادی مرورگر برای input[type=date] باز می‌شود.
   مقدار ارسالی به سرور همچنان میلادی (Y-m-d) می‌ماند تا بقیه
   سامانه بدون تغییر کار کند.
   استفاده دستی: window.initJalaliDatepickers(container)
   ============================================================ */
'use strict';

/* ===== تبدیل تاریخ (پورت jdf.php) ===== */
function gregorianToJalali(gy, gm, gd) {
    var g_d_m = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    gy = parseInt(gy, 10); gm = parseInt(gm, 10); gd = parseInt(gd, 10);
    var jy = (gy > 1600) ? 979 : 0;
    gy -= (gy > 1600) ? 1600 : 621;
    var gy2 = (gm > 2) ? (gy + 1) : gy;
    var days = (365 * gy) + Math.trunc((gy2 + 3) / 4) - Math.trunc((gy2 + 99) / 100)
             + Math.trunc((gy2 + 399) / 400) - 80 + gd + g_d_m[gm - 1];
    jy += 33 * Math.trunc(days / 12053); days %= 12053;
    jy += 4 * Math.trunc(days / 1461);   days %= 1461;
    jy += Math.trunc((days - 1) / 365);
    if (days > 365) days = (days - 1) % 365;
    var jm, jd;
    if (days < 186) {
        jm = 1 + Math.floor(days / 31);
        jd = 1 + (days % 31);
    } else {
        jm = 7 + Math.floor((days - 186) / 30);
        jd = 1 + ((days - 186) % 30);
    }
    return [jy, jm, jd];
}

function jalaliToGregorian(jy, jm, jd) {
    jy = parseInt(jy, 10); jm = parseInt(jm, 10); jd = parseInt(jd, 10);
    var gy = (jy > 979) ? 1600 : 621;
    jy -= (jy > 979) ? 979 : 0;
    var days = (365 * jy) + (Math.trunc(jy / 33) * 8) + Math.trunc(((jy % 33) + 3) / 4)
             + 78 + jd + ((jm < 7) ? (jm - 1) * 31 : ((jm - 7) * 30) + 186);
    gy += 400 * Math.trunc(days / 146097); days %= 146097;
    if (days > 36524) {
        days--;
        gy += 100 * Math.trunc(days / 36524); days %= 36524;
        if (days >= 365) days++;
    }
    gy += 4 * Math.trunc(days / 1461); days %= 1461;
    gy += Math.trunc((days - 1) / 365);
    if (days > 365) days = (days - 1) % 365;
    var gd = days + 1;
    var leap = ((gy % 4 === 0) && (gy % 100 !== 0)) || (gy % 400 === 0);
    var md = [31, leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    var gm = 0;
    for (var i = 0; i < 12; i++) {
        if (gd <= md[i]) { gm = i + 1; break; }
        gd -= md[i];
    }
    return [gy, gm, gd];
}

function jalaliMonthLength(jy, jm) {
    var a = jalaliToGregorian(jy, jm, 1);
    var njm = jm + 1, njy = jy;
    if (njm > 12) { njm = 1; njy++; }
    var b = jalaliToGregorian(njy, njm, 1);
    return Math.round((new Date(b[0], b[1] - 1, b[2]) - new Date(a[0], a[1] - 1, a[2])) / 86400000);
}

function pad2(n) { return (n < 10 ? '0' : '') + n; }

var JALALI_MONTHS = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور',
                     'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
var JALALI_WEEKDAYS = ['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج'];

function normalizeJalaliText(text) {
    text = String(text == null ? '' : text);
    if (typeof window !== 'undefined' && typeof window.normalizeNumericText === 'function') {
        text = window.normalizeNumericText(text);
    } else {
        text = text.replace(/[۰-۹]/g, function (d) { return String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)); })
                   .replace(/[٠-٩]/g, function (d) { return String('٠١٢٣٤٥٦٧٨٩'.indexOf(d)); });
    }
    return text.replace(/[٫]/g, '.').replace(/\s+/g, '');
}

/* تجزیه متن تایپ‌شده کاربر به تاریخ شمسی؛ خروجی [jy,jm,jd] یا null */
function parseJalaliText(text) {
    var t = normalizeJalaliText(text).replace(/[-.]/g, '/');
    var m;
    if ((m = t.match(/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/))) {
        var jy = +m[1], jm = +m[2], jd = +m[3];
    } else if ((m = t.match(/^(\d{4})(\d{2})(\d{2})$/))) {
        var jy = +m[1], jm = +m[2], jd = +m[3];
    } else {
        return null;
    }
    if (jy < 1200 || jy > 1600 || jm < 1 || jm > 12 || jd < 1) return null;
    if (jd > jalaliMonthLength(jy, jm)) return null;
    return [jy, jm, jd];
}

function formatJalali(jy, jm, jd) { return jy + '/' + pad2(jm) + '/' + pad2(jd); }

/* ===== ویجت ===== */
var jpManaged = [];
var jpPopup = null;
var jpState = null; // {input, display, isDatetime}

function jpEnsureStyles() {
    if (document.getElementById('jalali-picker-style')) return;
    var css = '' +
    '.jalali-display { direction: ltr; text-align: center; padding: 0.5rem 0.7rem;' +
    '  border: 1.5px solid #33456e; border-radius: 8px; background: #17233e; color: #e6ecf7;' +
    '  font-size: 0.85rem; font-family: inherit; }' +
    '#jalaliPicker { position: fixed; z-index: 3000; display: none; direction: rtl;' +
    '  background: #17233e; color: #e6ecf7; border: 1px solid #33456e; border-radius: 12px;' +
    '  box-shadow: 0 16px 48px rgba(0,0,0,.5); padding: 10px; width: 252px;' +
    '  font-family: inherit; user-select: none; }' +
    '#jalaliPicker .jp-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 6px; }' +
    '#jalaliPicker .jp-title { font-weight: 800; font-size: 0.85rem; min-width: 96px; text-align: center; }' +
    '#jalaliPicker .jp-nav { background: #1c2a49; color: #cbd5e8; border: none; border-radius: 6px;' +
    '  width: 26px; height: 26px; cursor: pointer; font-size: 0.8rem; }' +
    '#jalaliPicker .jp-nav:hover { background: #f97316; color: #fff; }' +
    '#jalaliPicker .jp-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 2px; }' +
    '#jalaliPicker .jp-wd { font-size: 0.68rem; font-weight: 700; color: #8fa0bd; text-align: center; padding: 3px 0; }' +
    '#jalaliPicker .jp-day { border: none; background: transparent; color: #e6ecf7; border-radius: 6px;' +
    '  padding: 6px 0; font-size: 0.8rem; cursor: pointer; font-family: inherit; }' +
    '#jalaliPicker .jp-day:hover { background: #1c2a49; }' +
    '#jalaliPicker .jp-day.empty { visibility: hidden; pointer-events: none; }' +
    '#jalaliPicker .jp-day.today { box-shadow: inset 0 0 0 1px #f97316; }' +
    '#jalaliPicker .jp-day.selected { background: #f97316; color: #fff; font-weight: 800; }' +
    '#jalaliPicker .jp-foot { display: flex; gap: 6px; margin-top: 8px; }' +
    '#jalaliPicker .jp-foot .jp-act { flex: 1; border: none; border-radius: 8px; padding: 6px 0;' +
    '  font-size: 0.75rem; font-weight: 700; cursor: pointer; font-family: inherit; background: #1c2a49; color: #cbd5e8; }' +
    '#jalaliPicker .jp-foot .jp-act:hover { background: #f97316; color: #fff; }' +
    '#jalaliPicker .jp-time-row { display: flex; align-items: center; gap: 6px; margin-top: 8px; font-size: 0.75rem; color: #8fa0bd; }' +
    '#jalaliPicker .jp-time-row input { flex: 1; background: #121b30; color: #e6ecf7; border: 1px solid #33456e;' +
    '  border-radius: 6px; padding: 4px 6px; font-family: inherit; direction: ltr; text-align: center; }';
    var style = document.createElement('style');
    style.id = 'jalali-picker-style';
    style.textContent = css;
    document.head.appendChild(style);
}

function jpEnsurePopup() {
    if (jpPopup) return jpPopup;
    jpEnsureStyles();
    jpPopup = document.createElement('div');
    jpPopup.id = 'jalaliPicker';
    document.body.appendChild(jpPopup);
    jpPopup.addEventListener('click', function (e) { e.stopPropagation(); });
    document.addEventListener('click', function (e) {
        if (jpState && !jpPopup.contains(e.target) && e.target !== jpState.display) jpClose();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && jpState) jpClose();
    });
    window.addEventListener('resize', function () { if (jpState) jpClose(); });
    return jpPopup;
}

function jpSetHiddenValue(val) {
    var inp = jpState.input;
    inp.value = val;
    inp.dispatchEvent(new Event('input', { bubbles: true }));
    inp.dispatchEvent(new Event('change', { bubbles: true }));
    inp.dataset.jalaliLast = val;
    jpSyncDisplay(inp);
}

function jpRender() {
    var st = jpState;
    var jy = st.viewJy, jm = st.viewJm;
    var todayJ = gregorianToJalali(new Date().getFullYear(), new Date().getMonth() + 1, new Date().getDate());
    var selected = parseJalaliText(st.display.value.split(' ')[0]);
    var len = jalaliMonthLength(jy, jm);
    var g = jalaliToGregorian(jy, jm, 1);
    var firstDow = (new Date(g[0], g[1] - 1, g[2]).getDay() + 1) % 7; // شنبه = 0

    var html = '<div class="jp-head">' +
        '<button type="button" class="jp-nav" data-nav="-12" title="سال قبل">«</button>' +
        '<button type="button" class="jp-nav" data-nav="-1" title="ماه قبل">‹</button>' +
        '<span class="jp-title">' + JALALI_MONTHS[jm - 1] + ' ' + jy + '</span>' +
        '<button type="button" class="jp-nav" data-nav="1" title="ماه بعد">›</button>' +
        '<button type="button" class="jp-nav" data-nav="12" title="سال بعد">»</button>' +
        '</div><div class="jp-grid">';
    JALALI_WEEKDAYS.forEach(function (w) { html += '<span class="jp-wd">' + w + '</span>'; });
    for (var i = 0; i < firstDow; i++) html += '<button type="button" class="jp-day empty"></button>';
    for (var d = 1; d <= len; d++) {
        var cls = 'jp-day';
        if (todayJ[0] === jy && todayJ[1] === jm && todayJ[2] === d) cls += ' today';
        if (selected && selected[0] === jy && selected[1] === jm && selected[2] === d) cls += ' selected';
        html += '<button type="button" class="' + cls + '" data-day="' + d + '">' + d + '</button>';
    }
    html += '</div>';
    if (st.isDatetime) {
        html += '<div class="jp-time-row"><span>ساعت:</span><input type="time" class="jp-time" value="' + (st.timePart || '') + '"></div>';
    }
    html += '<div class="jp-foot">' +
        '<button type="button" class="jp-act" data-act="today">امروز</button>' +
        '<button type="button" class="jp-act" data-act="clear">پاک کردن</button>' +
        '<button type="button" class="jp-act" data-act="close">بستن</button>' +
        '</div>';
    jpPopup.innerHTML = html;

    jpPopup.querySelectorAll('[data-nav]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var step = parseInt(this.getAttribute('data-nav'), 10);
            var m = st.viewJm + step, y = st.viewJy;
            while (m > 12) { m -= 12; y++; }
            while (m < 1) { m += 12; y--; }
            st.viewJy = y; st.viewJm = m;
            jpRender();
        });
    });
    jpPopup.querySelectorAll('[data-day]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var d = parseInt(this.getAttribute('data-day'), 10);
            var g = jalaliToGregorian(st.viewJy, st.viewJm, d);
            var val = g[0] + '-' + pad2(g[1]) + '-' + pad2(g[2]);
            if (st.isDatetime) val += 'T' + (st.timePart || '00:00');
            jpSetHiddenValue(val);
            jpRender();
            setTimeout(jpClose, 150);
        });
    });
    jpPopup.querySelectorAll('[data-act]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var act = this.getAttribute('data-act');
            if (act === 'today') {
                var now = new Date();
                var g = [now.getFullYear(), now.getMonth() + 1, now.getDate()];
                var j = gregorianToJalali(g[0], g[1], g[2]);
                st.viewJy = j[0]; st.viewJm = j[1];
                var val = g[0] + '-' + pad2(g[1]) + '-' + pad2(g[2]);
                if (st.isDatetime) val += 'T' + (st.timePart || now.toTimeString().substring(0, 5));
                jpSetHiddenValue(val);
                jpRender();
            } else if (act === 'clear') {
                jpSetHiddenValue('');
                jpRender();
            } else {
                jpClose();
            }
        });
    });
    var timeInput = jpPopup.querySelector('.jp-time');
    if (timeInput) {
        timeInput.addEventListener('change', function () {
            st.timePart = this.value || '00:00';
            var g = st.input.value ? st.input.value.split('T')[0] : '';
            if (g) jpSetHiddenValue(g + 'T' + st.timePart);
        });
    }
}

function jpPosition() {
    var r = jpState.display.getBoundingClientRect();
    var h = jpPopup.offsetHeight || 320;
    var top = (r.bottom + 6 + h > window.innerHeight) ? Math.max(8, r.top - h - 6) : r.bottom + 6;
    var left = Math.min(Math.max(8, r.left), window.innerWidth - jpPopup.offsetWidth - 8);
    jpPopup.style.top = top + 'px';
    jpPopup.style.left = left + 'px';
    jpPopup.style.display = 'block';
}

function jpOpen(display) {
    var st = jpState;
    var cur = parseJalaliText(st.display.value.split(' ')[0]);
    if (cur) { st.viewJy = cur[0]; st.viewJm = cur[1]; }
    else {
        var t = gregorianToJalali(new Date().getFullYear(), new Date().getMonth() + 1, new Date().getDate());
        st.viewJy = t[0]; st.viewJm = t[1];
    }
    jpEnsurePopup();
    jpRender();
    jpPosition();
}

function jpClose() {
    if (jpPopup) jpPopup.style.display = 'none';
    jpState = null;
}

function jpSyncDisplay(inp) {
    var display = inp.jalaliDisplay;
    if (!display) return;
    var v = inp.value || '';
    if (!v) { display.value = ''; return; }
    var datePart = v.split('T')[0];
    var p = datePart.split('-');
    if (p.length !== 3) { display.value = v; return; }
    var j = gregorianToJalali(p[0], p[1], p[2]);
    var text = formatJalali(j[0], j[1], j[2]);
    if (inp.type === 'datetime-local' && v.indexOf('T') !== -1) {
        text += ' ' + v.split('T')[1].substring(0, 5);
    }
    display.value = text;
}

function initJalaliDatePicker(inp) {
    if (!inp || inp.dataset.jalaliManaged || inp.getAttribute('data-gregorian') === '1') return;
    inp.dataset.jalaliManaged = '1';
    inp.dataset.jalaliLast = inp.value || '';

    var display = document.createElement('input');
    display.type = 'text';
    display.className = 'jalali-display';
    display.placeholder = 'تاریخ شمسی — مثلاً ۱۴۰۵/۰۶/۰۸';
    display.setAttribute('autocomplete', 'off');
    if (inp.disabled) display.disabled = true;
    inp.jalaliDisplay = display;
    inp.parentNode.insertBefore(display, inp);
    inp.style.display = 'none';
    jpSyncDisplay(inp);

    display.addEventListener('click', function () {
        if (display.disabled) return;
        jpState = {
            input: inp,
            display: display,
            isDatetime: inp.type === 'datetime-local',
            timePart: inp.value && inp.value.indexOf('T') !== -1 ? inp.value.split('T')[1].substring(0, 5) : ''
        };
        jpOpen(display);
    });

    display.addEventListener('input', function () {
        var parsed = parseJalaliText(display.value.split(' ')[0]);
        if (parsed) {
            var g = jalaliToGregorian(parsed[0], parsed[1], parsed[2]);
            var val = g[0] + '-' + pad2(g[1]) + '-' + pad2(g[2]);
            if (inp.type === 'datetime-local') {
                var time = display.value.indexOf(' ') !== -1 ? display.value.split(' ')[1] : '';
                val += 'T' + (time || (inp.value && inp.value.indexOf('T') !== -1 ? inp.value.split('T')[1] : '00:00')).substring(0, 5);
            }
            inp.value = val;
            inp.dataset.jalaliLast = val;
            inp.dispatchEvent(new Event('input', { bubbles: true }));
            inp.dispatchEvent(new Event('change', { bubbles: true }));
        }
    });

    display.addEventListener('blur', function () { setTimeout(function () { jpSyncDisplay(inp); }, 200); });

    jpManaged.push(inp);
}

function initJalaliDatepickers(root) {
    (root || document).querySelectorAll('input[type="date"], input[type="datetime-local"]').forEach(function (inp) {
        if (inp.type === 'datetime-local' && inp.getAttribute('data-gregorian') === '1') return;
        initJalaliDatePicker(inp);
    });
}

/* پوشش فیلدهای پویا: با کلیک/فوکوس روی هر input[type=date] جدید */
if (typeof document !== 'undefined') {
    ['focusin', 'click'].forEach(function (evt) {
        document.addEventListener(evt, function (e) {
            var t = e.target;
            if (t && t.matches && t.matches('input[type="date"], input[type="datetime-local"]') && !t.dataset.jalaliManaged) {
                initJalaliDatePicker(t);
                if (t.jalaliDisplay && !t.disabled) t.jalaliDisplay.dispatchEvent(new Event('click'));
            }
        }, true);
    });

    /* همگام‌سازی با تغییرات برنامه‌ای مقدار (مثلاً هنگام باز شدن مودال‌ها) */
    setInterval(function () {
        jpManaged.forEach(function (inp) {
            var v = inp.value || '';
            if (v !== inp.dataset.jalaliLast) {
                inp.dataset.jalaliLast = v;
                jpSyncDisplay(inp);
            }
        });
    }, 250);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { initJalaliDatepickers(document); });
    } else {
        initJalaliDatepickers(document);
    }
}

window.initJalaliDatepickers = initJalaliDatepickers;
window.gregorianToJalali = gregorianToJalali;
window.jalaliToGregorian = jalaliToGregorian;
