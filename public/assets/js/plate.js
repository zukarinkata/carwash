/* ===== Iranian License Plate Formatter ===== */
function plateEsc(t) {
    if (!t && t !== 0) return '';
    var d = document.createElement('div');
    d.textContent = String(t);
    return d.innerHTML;
}

function toLatinDigits(s) {
    if (!s) return '';
    return String(s).replace(/[\u06F0-\u06F9]/g, function(d) {
        return '\u06F0\u06F1\u06F2\u06F3\u06F4\u06F5\u06F6\u06F7\u06F8\u06F9'.indexOf(d);
    }).replace(/[\u0660-\u0669]/g, function(d) {
        return '\u0660\u0661\u0662\u0663\u0664\u0665\u0666\u0667\u0668\u0669'.indexOf(d);
    });
}

function parsePlate(raw) {
    if (!raw) return null;
    var s = toLatinDigits(String(raw).trim()).replace(/[\s\-_\.\/\\]+/g, '').replace(/\u060C/g, '');
    if (s.length < 3) return null;
    var m = s.match(/(\d{1,2})(\D)(\d+)/);
    if (m) {
        var d1 = m[1].length < 2 ? '0' + m[1] : m[1];
        var lt = m[2].replace(/\u0643/g, '\u06A9').replace(/\u064A/g, '\u06CC');
        var rest = m[3];
        if (rest.length >= 5) return { d1: d1, letter: lt, d2: rest.substring(0, 3), d3: rest.substring(rest.length - 2) };
        if (rest.length === 4) return { d1: d1, letter: lt, d2: rest.substring(0, 2), d3: rest.substring(2) };
        if (rest.length === 3) return { d1: d1, letter: lt, d2: rest, d3: '' };
        return { d1: d1, letter: lt, d2: '', d3: rest };
    }
    var p = raw.replace(/\s+/g, ' ').trim().split(' ');
    if (p.length >= 3) return { d1: p[0], letter: p[1], d2: p[2], d3: p[3] || '' };
    return { d1: raw, letter: '', d2: '', d3: '' };
}

function renderPlate(raw, size) {
    try {
        size = size || 'md';
        if (!raw) return '';
        var p = parsePlate(raw);
        if (!p) return plateEsc(raw);
        var sizes = {
            sm: { p: '2px 4px', f: '0.7rem', h: '18px', lw: '18px' },
            md: { p: '4px 8px', f: '0.85rem', h: '26px', lw: '24px' },
            lg: { p: '6px 12px', f: '1.1rem', h: '36px', lw: '32px' }
        };
        var sz = sizes[size] || sizes.md;
        var box = 'display:inline-table;border:2px solid #1e293b;border-radius:6px;background:#fff;font-family:Tahoma,Arial,sans-serif;direction:ltr;line-height:1;box-shadow:0 1px 3px rgba(0,0,0,.1);border-collapse:collapse;';
        var seg = 'display:table-cell;padding:' + sz.p + ';font-size:' + sz.f + ';line-height:' + sz.h + ';font-weight:900;color:#1e293b;text-align:center;white-space:nowrap;border-left:2px solid #1e293b;';
        var lt = 'display:table-cell;padding:' + sz.p + ';font-size:' + sz.f + ';line-height:' + sz.h + ';font-weight:900;background:#1e293b;color:#fff;text-align:center;min-width:' + sz.lw + ';white-space:nowrap;border-left:2px solid #1e293b;';
        var ar = 'display:table-cell;padding:' + sz.p + ';font-size:' + sz.f + ';line-height:' + sz.h + ';font-weight:900;background:#fef3c7;color:#92400e;text-align:center;white-space:nowrap;border-left:2px solid #1e293b;';
        return '<span style="' + box + '" title="' + plateEsc(raw) + '">' +
            '<span style="' + seg + '">' + plateEsc(p.d1) + '</span>' +
            '<span style="' + lt + '">' + plateEsc(p.letter) + '</span>' +
            '<span style="' + seg + '">' + plateEsc(p.d2) + '</span>' +
            '<span style="' + ar + '">' + plateEsc(p.d3) + '</span></span>';
    } catch (e) {
        return plateEsc(raw);
    }
}
