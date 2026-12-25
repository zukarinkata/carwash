<?php
function plateToLatin($s) {
    $fa = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'];
    $s = str_replace($fa, ['0','1','2','3','4','5','6','7','8','9'], $s);
    $s = str_replace(['ي','ك'], ['ی','ک'], $s);
    $s = str_replace(['‌','‎','‏'], '', $s);
    return $s;
}

function parsePlateParts($raw) {

    $clean = trim($raw);

    $clean = str_replace(
        ['ي','ك','‌','‎','‏'],
        ['ی','ک','','',''],
        $clean
    );

    $latin = plateToLatin($clean);

    if (preg_match('/(\d{2})\s*([^\d\s])\s*(\d{3})\s*(\d{2})/u', $latin, $m)) {
        return [
            'd1'     => $m[1],
            'letter' => $m[2],
            'd2'     => $m[3],
            'd3'     => $m[4]
        ];
    }

    $noSep = preg_replace('/[^\p{L}\p{N}]/u', '', $latin);

    if (preg_match('/(\d{2})([^\d])(\d{3})(\d{2})/u', $noSep, $m)) {
        return [
            'd1'     => $m[1],
            'letter' => $m[2],
            'd2'     => $m[3],
            'd3'     => $m[4]
        ];
    }

    return [
        'd1'     => $raw,
        'letter' => '',
        'd2'     => '',
        'd3'     => ''
    ];
}

function plateHtml($raw, $size = 'md') {
    $p = parsePlateParts($raw);
    $h = function($v) { return htmlspecialchars($v); };

    $sz = ['sm'=>['p'=>'2px 4px','f'=>'0.7rem','h'=>'18px','lw'=>'18px'],
           'md'=>['p'=>'4px 8px','f'=>'0.85rem','h'=>'26px','lw'=>'24px'],
           'lg'=>['p'=>'6px 12px','f'=>'1.1rem','h'=>'36px','lw'=>'32px']];
    $s = $sz[$size] ?? $sz['md'];

    $box = "display:inline-table;border:2px solid #1e293b;border-radius:6px;background:#fff;font-family:Tahoma,Arial,sans-serif;direction:ltr;line-height:1;box-shadow:0 1px 3px rgba(0,0,0,.1);border-collapse:collapse;";
    $c1 = "display:table-cell;padding:{$s['p']};font-size:{$s['f']};line-height:{$s['h']};font-weight:900;color:#1e293b;text-align:center;white-space:nowrap;border-left:2px solid #1e293b;";
    $cl = "display:table-cell;padding:{$s['p']};font-size:{$s['f']};line-height:{$s['h']};font-weight:900;background:#1e293b;color:#fff;text-align:center;min-width:{$s['lw']};white-space:nowrap;border-left:2px solid #1e293b;";
    $ca = "display:table-cell;padding:{$s['p']};font-size:{$s['f']};line-height:{$s['h']};font-weight:900;background:#fef3c7;color:#92400e;text-align:center;white-space:nowrap;border-left:2px solid #1e293b;";

    return '<span style="'.$box.'" title="'.$h($raw).'">'.
        '<span style="'.$c1.'">'.$h($p['d1']).'</span>'.
        '<span style="'.$cl.'">'.$h($p['letter']).'</span>'.
        '<span style="'.$c1.'">'.$h($p['d2']).'</span>'.
        '<span style="'.$ca.'">'.$h($p['d3']).'</span>'.
        '</span>';
}
