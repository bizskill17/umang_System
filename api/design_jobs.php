<?php
/* What a job holds, its rates and what may be billed of it (owner, 25/12/2026: "Whatever is designed, the same itself is produced").
   A job item made from a design row carries src "D:<design>:<row>". Item, location, size and quantity come from that row, never from the form.
   Every other item is typed by hand and has nothing to do with the quotation (owner, 26/12/2026: "No link with quotation"). It carries src "J:<its own name>", given here once and kept:
   the item numbers L1, L2 are given again while no work has started, so a rate kept by number could move to another item. Both kinds are billed from the job.
   Only a job made before that from the items of a quotation still names them, "<quotation>:<line>", and is billed from there. A free rework job has no src and is never billed.
   Rates are kept for each project in project_rates: rates[src] = {rate, per: 'area' (sq. ft.), 'inch' (running inch: height or width, the higher one, x quantity x rate) or 'piece', disc, gst}. Without one, the rate of the same item in the approved quotation counts, if there is only one. */
if (!defined('UMANG_VENDOR_FINANCE')) { http_response_code(404); exit; }
const DJ_AREA = ['foot' => 1, 'inch' => 1 / 144, 'cm' => 1 / 900, 'metre' => 10.7639];

function rcLike2(string $path, string $id): array { $o = []; foreach (query('SELECT body FROM umang_documents WHERE collection_path=? AND body LIKE ?', [$path, '%"' . $id . '"%'])->fetchAll(PDO::FETCH_COLUMN) as $raw) $o[] = json_decode($raw, true); return $o; }
function djParse(string $src): ?array { return preg_match('/^D:([a-zA-Z0-9_-]{1,96}):(\d{1,6})$/D', $src, $m) ? [$m[1], $m[2]] : null; }
function djSrcs(array $items): array { $o = []; foreach ($items as $it) if (djParse((string)($it['src'] ?? ''))) $o[(string)$it['src']] = $it; return $o; }
function djTyped(string $src): bool { return (bool)preg_match('/^J:[a-f0-9]{16}$/D', $src); }
function djOwn(string $src): bool { return djTyped($src) || djParse($src) !== null; } // billed from the job, not from a quotation
/* The items of all jobs of a project, the oldest job first: [src, item, number of its job]. An order that was canceled later keeps an item with its first quantity. */
function djItems(string $pid): array {
    $o = []; if ($pid === '') return $o; $l = array_filter(rcLike2('jobs', $pid), fn($j) => ($j['project_id'] ?? '') === $pid && (($j['status'] ?? '') !== 'Canceled' || !empty($j['short_close'])));
    usort($l, fn($a, $b) => [(string)($a['fy'] ?? ''), (int)($a['seq'] ?? 0)] <=> [(string)($b['fy'] ?? ''), (int)($b['seq'] ?? 0)]);
    foreach ($l as $j)
        foreach ((array)(($j['short_close'] ?? [])['items'] ?? $j['items'] ?? []) as $it) $o[] = [(string)($it['src'] ?? ''), $it, (string)($j['no'] ?? '')];
    return $o;
}
/* Called for every job that is saved, before djCheckJob: names the typed items, and keeps what is already on a proforma. */
function djCheckTyped(array &$b, ?array $old): void {
    $was = []; foreach ((array)($old['items'] ?? []) as $it) $was[(string)($it['src'] ?? '')] = $it; $off = ($b['status'] ?? '') === 'Canceled' && ($old['status'] ?? '') !== 'Canceled';
    if (!empty($b['rework']) || ($old && !$off && ($b['items'] ?? null) == ($old['items'] ?? null))) return;
    $items = array_values((array)($b['items'] ?? [])); $now = [];
    if (!$off) foreach ($items as &$it) {
        $s = (string)($it['src'] ?? ''); $w = $was[$s] ?? null; if (djParse($s)) { $now[$s] = $it; continue; }
        // An item of a quotation stays only in a job that already had it. A typed item keeps its name as long as it is the same item.
        if ($s === '' || !$w || (djTyped($s) && (isset($now[$s]) || ($w['item_id'] ?? '') !== ($it['item_id'] ?? '')))) $it['src'] = $s = 'J:' . bin2hex(random_bytes(8));
        $now[$s] = $it; if (!djTyped($s)) continue;
        if (trim((string)($it['item_id'] ?? '')) === '') businessError('Choose the item in every row.'); if (!((float)($it['qty'] ?? 0) > 0)) businessError('Enter a quantity above 0 in every row.'); if (trim((string)($it['uom'] ?? '')) === '') businessError('Choose a unit in every row.');
        if (perInch(['height' => 1] + $it)) { if (!perInch($it)) businessError('Enter the height or the width of an item in Running Inch.'); continue; } // one side is enough
        $a = (float)($it['width'] ?? 0) > 0; if ($a !== ((float)($it['height'] ?? 0) > 0)) businessError('Enter both Width and Height of an item, or none.'); if ($a && !djSized($it)) businessError('An item with a size has the unit Foot, Inch, cm or Metre.');
    }
    unset($it); if (!$off) $b['items'] = $items; if (!$old) return;
    if (!$off && !empty((document('projects', (string)($old['project_id'] ?? '')) ?? [])['order_canceled'])) {
        $had = []; foreach ((array)($old['items'] ?? []) as $it) $had[(string)($it['src'] ?? '')] = ($had[(string)($it['src'] ?? '')] ?? 0) + (float)($it['qty'] ?? 0); foreach ($items as $it) $had[$it['src']] = ($had[$it['src']] ?? 0) - (float)($it['qty'] ?? 0);
        if (min($had ?: [0]) < -1e-6) businessError('This order is canceled, so nothing can be added to its jobs.');
    }
    if (!array_filter(array_keys($was), 'djOwn')) return;
    // An item that is on a proforma stays in the job, and is not made worth less than what is billed. One that is not touched is not looked at: while its quotation is revised, the rate may not be known.
    $pid = (string)($old['project_id'] ?? ''); $paid = pfBilled('"' . $pid . '"'); $rate = null; $name = fn($it) => (mName('items', $it['item_id'] ?? '') ?: 'An item') . ' ';
    foreach ($was as $s => $w) if (djOwn((string)$s) && ($done = $paid[$s] ?? 0) > PF_TOL) {
        if ($off) businessError($name($w) . 'of this job is on a proforma invoice, so the job can\'t be canceled. Cancel that proforma first.'); if (!isset($now[$s])) businessError($name($w) . 'is on a proforma invoice, so it stays in this job as it is. Cancel that proforma first.');
        $x = $now[$s]; $far = fn($k) => abs((float)($x[$k] ?? 0) - (float)($w[$k] ?? 0)) > 1e-9; $size = $far('width') || $far('height') || strcasecmp(trim((string)($x['uom'] ?? '')), trim((string)($w['uom'] ?? ''))) !== 0; if (!$size && (float)$x['qty'] >= (float)$w['qty'] - 1e-9) continue;
        $rate ??= djRates($pid); $r = $rate($x, (string)$s); $r0 = $rate($w, (string)$s); if ((!$r || !$r0) && !$size) { // no rate is known now: the quantities on its proformas decide
            $q = 0; foreach (rcLike2('proformas', $pid) as $p) if (($p['project_id'] ?? '') === $pid && ($p['type'] ?? '') === 'Bill' && ($p['status'] ?? '') !== 'Canceled') foreach ((array)($p['lines'] ?? []) as $l) if (($l['src'] ?? '') === $s) $q += (float)($l['qty'] ?? 0) ?: INF;
            if ((float)$x['qty'] >= $q - 1e-6) continue;
        }
        if (!$r || !$r0 || djBase($x, $r) < min($done, djBase($w, $r0)) - PF_TOL) businessError($name($w) . 'is on proforma invoices with ' . number_format($done, 2) . ' before GST, so its size and quantity can\'t go below that.');
    }
}
/* Live jobs that hold one of these names (a design row "D:..", or an approval of a design), leaving one job out. */
function djJobsWith(array $keys, string $except = ''): array {
    $o = []; if (!$keys) return $o; $want = array_flip(array_map('strval', $keys));
    foreach (array_chunk(array_keys($want), 200) as $c) foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='jobs' AND id<>? AND (" . implode(' OR ', array_fill(0, count($c), 'body LIKE ?')) . ')', array_merge([$except], array_map(fn($x) => '%"' . $x . '"%', $c)))->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $j = json_decode($r['body'], true); if (($j['status'] ?? '') === 'Canceled') continue;
        foreach (array_merge(array_keys(djSrcs((array)($j['items'] ?? []))), (array)($j['design_lines'] ?? [])) as $k) if (isset($want[(string)$k])) { $o[$r['id']] = $j; break; }
    }
    return $o;
}
/* A row can be put in a job when the client approved it, it is of this project (or of its lead) and it is in no other live job. Returns the rows. */
function djTake(array $srcs, string $pid, string $job): array {
    $lead = (string)((document('projects', $pid) ?? [])['lead_id'] ?? ''); $D = $o = $keys = [];
    foreach ($srcs as $src) {
        [$did, $k] = djParse($src) ?? ['', '']; if ($did === '') businessError('Only designs approved by the client can be put in a job.');
        $d = $D[$did] ??= document('designs', $did, true) ?? []; // locked, so two people can't take the same design
        if (($d['project_id'] ?? '') !== $pid && !(empty($d['project_id']) && $lead !== '' && ($d['lead_id'] ?? '') === $lead)) businessError('These approved designs belong to another project.');
        $l = null; foreach ((array)($d['lines'] ?? []) as $x) if ((string)$x['k'] === $k) $l = $x;
        if (!$l || ($l['st'] ?? '') !== 'approved' || ($d['status'] ?? '') === 'Canceled') businessError('Design ' . $k . ' of ' . ($d['no'] ?? '') . ' is not approved by the client now, so it can\'t be put in a job.');
        $o[$src] = $l + ['_designer' => (string)($d['designer'] ?? '')]; $keys[] = $src; if (!empty($l['ok'])) $keys[] = (string)$l['ok'];
    }
    foreach (djJobsWith($keys, $job) as $j) businessError('These approved designs are already in Job ' . ($j['no'] ?? '') . '. Refresh the page.');
    return $o;
}
/* Called for every job that is saved. True when the job is made from design rows. */
function djCheckJob(string $id, array &$b, ?array $old): bool {
    $items = array_values((array)($b['items'] ?? [])); $now = djSrcs($items); $was = djSrcs((array)($old['items'] ?? []));
    if (!$now) { if ($was && ($b['status'] ?? '') !== 'Canceled') businessError('A job made from designs keeps at least one design. Cancel the job instead.'); return false; }
    if (($b['status'] ?? '') === 'Canceled' || ($old && ($old['status'] ?? '') !== 'Canceled' && ($b['items'] ?? null) == ($old['items'] ?? null))) return true;
    if (!empty($b['rework'])) businessError('A free rework job is not made from approved designs.');
    if (count($now) !== count($items)) businessError('A job made from designs has only designs in it. Make another job for the other items.');
    if (count($items) > 1000) businessError('One job can have at most 1000 designs.');
    $new = $old && ($old['status'] ?? '') === 'Canceled' ? array_keys($now) : array_keys(array_diff_key($now, $was)); $rows = djTake($new, (string)($b['project_id'] ?? ''), $id);
    foreach ($items as &$it) {
        $src = (string)$it['src']; $l = $rows[$src] ?? null; $w = $was[$src] ?? null; if (($it['type'] ?? '') !== 'Production') businessError('A designed item is always Production.');
        foreach (['item_id', 'description', 'location', 'uom'] as $f) $it[$f] = trim((string)(($l ?? $w)[$f] ?? '')); foreach (['width', 'height'] as $f) $it[$f] = (string)(($l ?? $w)[$f] ?? '');
        $it['qty'] = (float)($l ?? $w)['qty'];
    }
    unset($it); $b['items'] = $items; if (!$old && $rows) $b['designer'] = reset($rows)['_designer'];
    return true;
}
/* Every item of the project that is billed from its job (designs and typed items), as a line that can be billed. */
function djLines(string $pid): array {
    static $memo = []; if (isset($memo[$pid])) return $memo[$pid]; $o = [];
    foreach (djItems($pid) as [$src, $it]) if (djOwn($src)) $o[$src] = ['kind' => '', 'item_id' => $it['item_id'] ?? '', 'description' => $it['description'] ?? '', 'width' => $it['width'] ?? '', 'height' => $it['height'] ?? '', 'uom' => $it['uom'] ?? '', 'qty' => (float)($it['qty'] ?? 0)];
    if (!$o) return $memo[$pid] = $o; $rate = djRates($pid);
    foreach ($o as $src => &$it) { $r = $rate($it, $src); $it['rated'] = (bool)$r; $it['rate'] = $r['rate'] ?? ''; $it['per'] = $r['per'] ?? ''; $it['disc_pct'] = $r['disc'] ?? ''; $it['gst_pct'] = $r['gst'] ?? '0'; $it['base'] = $r ? djBase($it, $r) : 0.0; }
    unset($it); return $memo[$pid] = $o;
}
/* The rate of an item: the saved one, or else the one of the quotation. */
function djRates(string $pid): callable { $saved = (array)((document('project_rates', $pid) ?? [])['rates'] ?? []); $auto = djAuto($pid); return fn(array $it, string $src): ?array => djFit($saved[$src] ?? null, $it) ?? djFit($auto($it, $src), $it); }
/* What the quantity of a line counts: pieces (also when it has a size), or its own unit. 200 Sq. Ft are not 200 pieces. */
function djCounts(array $it): string {
    if (djSized($it) || perInch($it)) return 'nos'; $u = (string)preg_replace('/[^a-z]/', '', strtolower((string)($it['uom'] ?? '')));
    return $u === '' || preg_match('/^(nos?|numbers?|pcs?|pieces?|each|units?)$/D', $u) ? 'nos' : (preg_match('/^(sqf(oo|ee)?t|squaref(oo|ee)t|sft)$/D', $u) ? 'sqft' : $u);
}
function djName(string $id): string { static $m = []; return $m[$id] ??= strtolower(preg_replace('/\s+/', ' ', trim((string)((document('masters/part-names/rows', $id) ?? document('masters/items/rows', $id) ?? [])['name'] ?? '')))); }
/* A rate per sq. ft. counts only for an item with a size, one per running inch only for an item in that unit with a height or a width. Every item can have a rate per piece (or per its unit). */
function djSized(array $it): bool { return (float)($it['width'] ?? 0) > 0 && (float)($it['height'] ?? 0) > 0 && isset(DJ_AREA[strtolower(trim((string)($it['uom'] ?? '')))]); }
function djFit(?array $r, array $it): ?array { $p = $r['per'] ?? ''; return $r && ($p === 'area' ? djSized($it) : ($p === 'inch' ? perInch($it) : true)) ? $r : null; }
function djBase(array $it, array $r): float {
    $q = (float)$it['qty']; if (($r['per'] ?? '') === 'area') $q *= (float)$it['width'] * (float)$it['height'] * (DJ_AREA[strtolower(trim((string)$it['uom']))] ?? 0);
    if (($r['per'] ?? '') === 'inch') $q *= max((float)($it['height'] ?? 0), (float)($it['width'] ?? 0));
    return round($q * (float)$r['rate'] * (1 - min(100, max(0, (float)($r['disc'] ?? 0))) / 100), 2);
}
/* The rate of an item in the approved quotations of the project; null when it is not there or there are two different ones. A rate per running inch is only for an item in Running Inch, and such an item takes no other.
   A typed item takes a rate without a size only when it is counted in the same unit; one per Sq. Ft also for a size. */
function djAuto(string $pid): callable {
    $by = $unit = []; foreach (pfQuotations($pid) as $q) if (($q['status'] ?? '') === 'Approved' && ($q['mode'] ?? '') !== 'upload') foreach ((array)($q['items'] ?? []) as $it) {
        if (($it['kind'] ?? '') === 'charge' || !((float)($it['rate'] ?? 0) > 0) || empty($it['item_id'])) continue; $run = perInch($it);
        $sized = (float)($it['width'] ?? 0) > 0 && (float)($it['height'] ?? 0) > 0 && isset(DJ_AREA[strtolower(trim((string)($it['uom'] ?? '')))]);
        $r = ['rate' => (float)$it['rate'], 'per' => $run ? 'inch' : ($sized ? 'area' : 'piece'), 'disc' => (float)($it['disc_pct'] ?? 0), 'gst' => (string)(float)($it['gst_pct'] ?? 0)]; $n = djName((string)$it['item_id']); $k = json_encode($r); $by[(int)$run][$n][$k] = $r; $unit[(int)$run][$n][$k][djCounts($it)] = 1;
    }
    return function (array $it, string $src) use ($by, $unit): ?array {
        $n = djName((string)($it['item_id'] ?? '')); $i = (int)perInch($it); $l = $n === '' ? [] : ($by[$i][$n] ?? []); if (count($l) !== 1) return null; $k = array_key_first($l); $r = $l[$k];
        if ($r['per'] !== 'piece' || !djTyped($src)) return $r; $u = $unit[$i][$n][$k]; $c = djCounts($it); return isset($u[$c]) ? $r : (djSized($it) && isset($u['sqft']) ? ['per' => 'area'] + $r : null);
    };
}
/* Quantity of each item that can be billed from its job: what is on saved delivery challans, less goods returned for credit. Installation does not hold a bill. */
function djReady(string $pid): array {
    $o = []; $jobs = [];
    foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='dispatches' AND body LIKE ?", ['%"' . $pid . '"%'])->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $d = json_decode($r['body'], true); if (($d['project_id'] ?? '') !== $pid) continue;
        foreach ((array)($d['items'] ?? []) as $x) {
            $j = $jobs[$x['job_id']] ??= document('jobs', (string)$x['job_id']) ?? []; $src = ''; foreach ((array)($j['items'] ?? []) as $it) if ($it['lid'] === $x['lid']) $src = (string)($it['src'] ?? ''); if (!djOwn($src)) continue;
            $o[$src] = ($o[$src] ?? 0) + (float)$x['qty'];
        }
    }
    foreach (rcLike2('sales_returns', $pid) as $r) if (($r['project_id'] ?? '') === $pid && ($r['status'] ?? '') === 'Active' && ($r['outcome'] ?? '') === 'Credit') foreach ((array)$r['items'] as $x) if (isset($o[$x['src'] ?? ''])) $o[$x['src']] -= (float)$x['qty'];
    return $o;
}
/* Of the items of its quotations: the quantity in older jobs made from them, what is on proformas, and if the whole line still counts, because the order was canceled before 26/12/2026 (its waivers were worked out from the whole line). */
function djOldJobs(string $pid): array {
    static $memo = []; if (isset($memo[$pid])) return $memo[$pid]; $in = []; $design = false; foreach (djItems($pid) as [$s, $x]) { if (djParse($s)) $design = true; elseif ($s !== '' && !djTyped($s)) $in[$s] = ($in[$s] ?? 0) + (float)($x['qty'] ?? 0); }
    $c = (document('projects', $pid) ?? [])['order_canceled'] ?? null; return $memo[$pid] = [$in, pfBilled('"' . $pid . '"'), $c && empty($c['by_job']) ? ($design ? 'Readymade' : 'all') : ''];
}
/* A quotation is billed for its charges. An item of it counts only for the part that is in an older job made from it, or on a proforma already; the same goods in a later job are billed from that job. */
function djQuoteLine(string $pid, string $src, array $it): ?array {
    if (($it['kind'] ?? '') === 'charge') return $it; [$in, $on, $whole] = djOldJobs($pid); if ($whole === 'all' || ($whole !== '' && ($it['make'] ?? '') === $whole)) return $it;
    $q = (float)($it['qty'] ?? 0); $b = (float)($it['base'] ?? 0); $f = min(1, max($q > 0 ? ($in[$src] ?? 0) / $q : 0, $b > 0 ? ($on[$src] ?? 0) / $b : 0)); if ($f <= 1e-9) return null;
    $it['qty'] = round($q * $f, 3); $it['base'] = round($b * $f, 2); return $it;
}
/* Goods that were billed from a quotation without a job (possible until 26/12/2026), or whose older job was canceled or made smaller afterwards: that money counts for the typed items of the same name, the oldest job first,
   so the same goods are not billed twice. src => amount. The same in lines() of assets/proforma.js. */
function djAhead(string $pid): array {
    $pool = $o = []; [$in, $on] = djOldJobs($pid); $cr = null;
    foreach (pfQuotations($pid) as $qid => $q) if (($q['status'] ?? '') !== 'Canceled' && ($q['mode'] ?? '') !== 'upload') foreach (pfLines($q) as $lk => $it) {
        $s = $qid . ':' . $lk; if (($it['kind'] ?? '') === 'charge' || ($on[$s] ?? 0) <= PF_TOL) continue; $cr ??= pfCredited($pid); $n = (float)($it['qty'] ?? 0);
        $x = $on[$s] - ($cr[$s] ?? 0) - (float)($it['base'] ?? 0) * min(1, $n > 0 ? ($in[$s] ?? 0) / $n : 0); if ($x > PF_TOL) $pool[djName((string)($it['item_id'] ?? ''))] = ($pool[djName((string)($it['item_id'] ?? ''))] ?? 0) + $x;
    }
    if ($pool) foreach (djLines($pid) as $s => $it) if (djTyped($s) && ($x = round(min($pool[djName((string)$it['item_id'])] ?? 0, $it['base']), 2)) > 0) { $o[$s] = $x; $pool[djName((string)$it['item_id'])] -= $x; }
    return $o;
}
/* Rates typed in the draft proforma. Only the rows that were changed are sent; the others stay. */
function djCheckRates(string $id, array &$b, ?array $old): void {
    if (!document('projects', $id)) businessError('Choose a project.'); $in = (array)($b['rates'] ?? []); $out = (array)($old['rates'] ?? []); $seen = []; $typed = $paid = null;
    foreach ($in as $src => $r) {
        if (($out[$src] ?? null) == $r) continue; $l = null; $src = (string)$src;
        if (djTyped($src)) { if ($typed === null) { $typed = []; foreach (djItems($id) as [$s, $x, $no]) $typed[$s] = [$x, $no]; } $l = $typed[$src][0] ?? null; $w = $l ? (mName('items', $l['item_id'] ?? '') ?: 'An item') . ' in Job ' . $typed[$src][1] . ': ' : ''; }
        else { [$did, $k] = djParse($src) ?? ['', '']; $d = $seen[$did] ??= ($did === '' ? [] : document('designs', $did) ?? []); foreach ((array)($d['lines'] ?? []) as $x) if ((string)$x['k'] === $k) $l = $x; $w = 'Design ' . $k . ' of ' . ($d['no'] ?? '') . ': '; }
        if (!$l) businessError('An item in this list is not there any more. Open it again.');
        if ($r === null) { $n = null; } else {
            foreach (['rate' => 'rate', 'disc' => 'discount', 'gst' => 'GST %'] as $f => $t) { $v = $r[$f] ?? ''; if ($v === '' && $f !== 'rate') $v = 0; if (!is_numeric($v) || !is_finite((float)$v) || (float)$v < 0 || ($f !== 'rate' && (float)$v > 100) || (float)$v > 1e9) businessError($w . 'enter the ' . $t . ' again.'); $r[$f] = (float)$v; }
            if (!($r['rate'] > 0)) businessError($w . 'enter a rate above 0.'); if (!in_array($r['per'] ?? '', ['area', 'inch', 'piece'], true)) businessError($w . 'choose Per Sq. Ft or Per Piece.'); if (!djFit($r, $l)) businessError($w . ($r['per'] === 'inch' ? 'it is not in Running Inch, so the rate can\'t be per running inch.' : 'it has no size in Foot, Inch, cm or Metre, so the rate can\'t be per sq. ft.'));
            $n = ['rate' => round($r['rate'], 4), 'per' => $r['per'], 'disc' => round($r['disc'], 4), 'gst' => (string)$r['gst']];
        }
        $done = ($paid ??= pfBilled('"' . $id . '"'))[$src] ?? 0;
        if ($done > 0 && (!$n || djBase($l, $n) < $done - PF_TOL)) businessError($w . number_format($done, 2) . ' before GST is already on proforma invoices, so the amount can\'t go below that.');
        if ($done > 0 && ($o0 = $out[$src] ?? null) && (string)(float)$o0['gst'] !== (string)(float)$n['gst']) businessError($w . 'it is already on a proforma invoice, so the GST % can\'t be changed.');
        if ($n) $out[$src] = $n; else unset($out[$src]);
    }
    $b['rates'] = (object)$out; $b['project_id'] = $id;
}
/* Who is sent rates: the Invoices screens, and everybody who sees all projects. A person with Own only gets those of their own projects (its owner, controller or lead people, who see the quotation with its amounts too); never somebody who has one task in it, like a designer. */
function djRatesRight(): bool { return partRight(['invoices.']) || (!partUser() && partRight(['projects.', 'quotations.'])); }
function djRatesOwn(): array {
    $o = []; if (partUser()) foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='project_rates' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $r) { $p = partFind('projects', (string)$r['id']); if ($p && empty($p['_p']) && empty($p['_np'])) $o[$r['id']] = json_decode($r['body'], true); }
    return $o;
}

/* Who may give the work of a job to a vendor (owner, 25/12/2026): Admin, the Project Owner and Project Controller of that project, and a person with the tick "Assign Outsource".
   Everyone else gives it in house, or marks it Required Outsource: need_outsource of the job, "<lid>|<step>" => quantity, target, remarks, by, at. */
const OS_RIGHT = 'right:assign-outsource';
// The tick is its own field of the user. All screens ticked does not give it (owner, 25/12/2026).
function osTick(): bool { global $user; return ($user['assign_outsource'] ?? null) === true || in_array(OS_RIGHT, (array)($user['allowed_views'] ?? []), true) && !isset($user['assign_outsource']); }
function osRight(): bool { global $user; return !empty($user['owner']) || osTick() || canManageUsers(); }
function osOwn(string $pid): bool { global $user; $p = $pid !== '' ? document('projects', $pid) : null; $me = (string)($user['id'] ?? ''); return $p && $me !== '' && (($p['owner'] ?? '') === $me || ($p['controller'] ?? '') === $me); }
function osMay(string $pid): bool { return osRight() || osOwn($pid); }
const OS_NO = 'You may give this work in house only. For a vendor, tick Required Outsource; the Admin, Project Owner or Project Controller then assigns it.';
/* A new vendor on an assignment, from any screen. */
function osGuard(array $b, ?array $old): void {
    $v = (string)($b['vendor_id'] ?? ''); if ($v === '' || $v === (string)($old['vendor_id'] ?? '')) return;
    if (!osMay((string)((document('jobs', (string)($b['job_id'] ?? '')) ?? [])['project_id'] ?? ''))) businessError(OS_NO);
}
function osUnit(array $j, string $lid): ?array {
    foreach ((array)($j['items'] ?? []) as $it) { if (!empty($it['cancel'])) continue; if (!empty($it['parts'])) { foreach ($it['parts'] as $p) if ($p['lid'] === $lid) return $p; } elseif ($it['lid'] === $lid) return $it; } return null;
}
function osUsed(string $jid): array { $o = []; foreach (rcLike2('job_assign', $jid) as $a) if (($a['job_id'] ?? '') === $jid) { $k = $a['lid'] . '|' . $a['stage']; $o[$k] = ($o[$k] ?? 0) + (!empty($a['closed']) ? (float)$a['completed'] : (float)$a['qty']); } return $o; }
/* The mark stays only for what nobody has yet. */
function osSet(array &$j, string $k, float $q): void { if ($q > 1e-6) $j['need_outsource'][$k]['qty'] = round($q, 3); else { unset($j['need_outsource'][$k]); if (empty($j['need_outsource'])) unset($j['need_outsource']); } }
function osAfter(array $a, ?array $old): void {
    $jid = (string)($a['job_id'] ?? ''); $k = ($a['lid'] ?? '') . '|' . ($a['stage'] ?? ''); $j = document('jobs', $jid, true); if (empty($j['need_outsource'][$k])) return;
    $n = (float)$j['need_outsource'][$k]['qty']; if (!$old && !empty($a['vendor_id']) && empty($a['from'])) $n -= (float)($a['qty'] ?? 0);
    $n = min($n, (float)((osUnit($j, (string)$a['lid']) ?? [])['qty'] ?? 0) - (osUsed($jid)[$k] ?? 0)); if (abs($n - (float)$j['need_outsource'][$k]['qty']) < 1e-6) return;
    osSet($j, $k, $n); vfPut('jobs', $jid, $j);
}
/* Tasks Pending Assigning: many tasks are given to one machine or one vendor in one save, or marked Required Outsource (outsource), or taken back from there (take_back). */
if ($action === 'jobtasks') {
    $tasks = (array)($input['tasks'] ?? []); $may = writeRights(); $me = (string)$user['id']; $ask = !empty($input['outsource']); $back = !empty($input['take_back']); $slug = fn($s) => strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $s), '-'));
    txBegin(); if (!$tasks || count($tasks) > 1000) vfFail('Tick between 1 and 1000 tasks.');
    foreach ($tasks as $i => $t) { $tasks[$i]['stage'] = $x = (string)($t['stage'] ?? $input['stage'] ?? ''); if ($x === '' || $x === 'Assembly') vfFail('Choose a step.'); }
    $machine = $ask || $back ? '' : (string)($input['machine_id'] ?? ''); $vendor = $ask || $back || $machine !== '' ? '' : (string)($input['vendor_id'] ?? '');
    if ($machine !== '') foreach ($tasks as $t) if (((document('masters/machines/rows', $machine) ?? [])['job_step'] ?? '') !== $t['stage']) vfFail('Choose a machine of this step.');
    if (!$ask && !$back && $machine === '' && ($vendor === '' || !document('masters/vendors/rows', $vendor))) vfFail('Choose a machine or a vendor.');
    $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d'); $date = $ask || $back ? $today : vfDate($input['date'] ?? ''); $target = $back ? '' : vfDate($input['target'] ?? ''); if (!$back && $target < $date) vfFail($ask ? 'The target date can\'t be before today.' : 'The target date can\'t be before the assignment date.');
    $now = gmdate('Y-m-d\TH:i:s.v\Z'); $J = $U = $made = $proj = []; $note = mb_substr(trim((string)($input['remarks'] ?? '')), 0, 2000);
    foreach ($tasks as $t) {
        $jid = (string)($t['job_id'] ?? ''); $lid = (string)($t['lid'] ?? ''); $stage = $t['stage']; $j = $J[$jid] ??= document('jobs', $jid, true) ?? []; $k = $lid . '|' . $stage; $pid = (string)($j['project_id'] ?? ''); $need = $j['need_outsource'][$k] ?? null;
        if (!$j || in_array($j['status'] ?? '', ['Canceled', 'Completed'], true)) vfFail('A job in this list is closed. Refresh the page.');
        $osm = osMay($pid); $mine = ($j['designer'] ?? '') === $me;
        $ok = $may === null || in_array('projects.assign-' . $slug($stage), $may, true) || osOwn($pid) || (in_array('design.pending-assign', $may, true) && ($mine || !partUser() || empty((partFind('jobs', $jid) ?? ['_p' => 9])['_p']))) || ($need && $osm && ($back || !empty($t['need'])));
        if (!$ok) { if (!in_array('design.pending-assign', $may, true) && !osTick()) { txRollback(); reject('You do not have permission to assign tasks.', 403); } vfFail('Job ' . ($j['no'] ?? '') . ' is not yours to assign.'); }
        if ($vendor !== '' && !$osm) vfFail(OS_NO);
        if ($back) { if (!$need) vfFail('A task is not waiting for outsource any more. Refresh the page.'); osSet($J[$jid], $k, 0); continue; }
        $u = osUnit($j, $lid); if (!$u || !in_array($stage, (array)($u['steps'] ?? []), true)) vfFail('A task is not there any more. Refresh the page.');
        $U[$jid] ??= osUsed($jid); $left = round((float)$u['qty'] - ($U[$jid][$k] ?? 0), 3); $wait = $need ? min((float)$need['qty'], max(0, $left)) : 0; $isNeed = !empty($t['need']);
        // What is marked Required Outsource is given from its own tile, the rest from the tile of the step.
        $left = round($isNeed ? $wait : $left - $wait, 3); $q = round((float)($t['qty'] ?? $left), 3);
        if ($left <= 1e-6 || $q <= 0 || $q > $left + 1e-6 || ($ask && $isNeed)) vfFail('A task of Job ' . ($j['no'] ?? '') . ' was just assigned by someone else. Refresh the page.');
        if ($ask) { $J[$jid]['need_outsource'][$k] = ['qty' => round($wait + $q, 3), 'target' => $target, 'remarks' => $note, 'by' => $me, 'at' => $now]; continue; }
        if ($isNeed) osSet($J[$jid], $k, $wait - $q);
        $U[$jid][$k] = ($U[$jid][$k] ?? 0) + $q; $proj[$pid] = 1;
        $made[bin2hex(random_bytes(12))] = ['job_id' => $jid, 'lid' => $lid, 'stage' => $stage, 'qty' => $q, 'date' => $date, 'assignedAt' => $now, 'target' => $target, 'remarks' => $note, 'completed' => 0, 'closed' => false, 'log' => [], 'machine_id' => $machine, 'assignee' => '', 'vendor_id' => $vendor, 'createdAt' => $now, 'updatedAt' => $now, 'rec_by' => $user['id'], 'rec_at' => $now];
    }
    if ($vendor !== '' && count($proj) > 1) vfFail('One Work Order is for one project. Tick the tasks of one project for a vendor.');
    foreach ($made as $aid => $a) vfPut('job_assign', $aid, $a);
    foreach ($J as $jid => $j) { if ($made && ($j['status'] ?? '') === 'Pending') $j['status'] = 'In Progress'; if ($j != document('jobs', $jid)) { $j['updatedAt'] = $now; vfPut('jobs', $jid, $j); } }
    txCommit(); foreach ($made as $aid => $a) try { msgOnWrite('job_assign', $aid, null, $a); } catch (Throwable $e) { error_log('Umang messaging queue: ' . get_class($e)); }
    reply(['ok' => true, 'ids' => array_keys($made)]);
}
