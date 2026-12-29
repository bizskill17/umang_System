<?php
/* What a job holds, its rates and what may be billed of it (owner, 25/12/2026: "Whatever is designed, the same itself is produced").
   A job item made from a design row carries src "D:<design>:<row>". Item, location, size and quantity come from that row, never from the form. After the job is made its size and quantity may be changed (owner, 28/12/2026), and its Item Name and Part (owner, 29/12/2026): djCheckJob. The design keeps its own.
   Every other item is typed by hand and has nothing to do with the quotation (owner, 26/12/2026: "No link with quotation"). It carries src "J:<its own name>", given here once and kept:
   the item numbers L1, L2 are given again while no work has started, so a rate kept by number could move to another item. Both kinds are billed from the job.
   A job made before that from the items of a quotation named them, "<quotation>:<line>". Those that were not billed yet became typed items (djUnlink, owner, 26/12/2026: "Both live"); one that is on a proforma keeps the old name and is billed from there. A free rework job has no src and is never billed.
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
        $s = (string)($it['src'] ?? ''); if (!isset($was[$s]) && !djOwn($s) && $s !== '') foreach ((array)($old['unlinked'] ?? []) as $u) if ($u['was'] === $s && isset($was[$u['now']]) && !isset($now[$u['now']])) { $it['src'] = $s = $u['now']; break; } // a form that was open while the item got its own name
        $w = $was[$s] ?? null; if (djParse($s)) { $now[$s] = $it; continue; }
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
/* The size sent for a design that is in this job already: null when it is as it was. Both sides with Foot, Inch, cm or Metre, or no size at all, as in the design itself. */
function djNewSize(array $in, array $was, callable $no): ?array {
    if (!isset($in['width'], $in['height'])) return null; // sent without its size
    $v = []; foreach (['width', 'height'] as $f) { $x = $in[$f] ?? $was[$f] ?? ''; $v[$f] = is_string($x) && trim($x) === '' ? 0.0 : (is_numeric($x) && is_finite((float)$x) ? round((float)$x, 3) : -1.0); }
    $u = trim((string)($in['uom'] ?? $was['uom'] ?? '')); $w = round((float)($was['width'] ?? 0), 3); $h = round((float)($was['height'] ?? 0), 3);
    if (abs($v['width'] - $w) < 1e-9 && abs($v['height'] - $h) < 1e-9 && ($u === trim((string)($was['uom'] ?? '')) || ($w <= 0 && $h <= 0))) return null;
    if (abs($v['width']) < 1e-9 && abs($v['height']) < 1e-9) return ['width' => '', 'height' => '', 'uom' => ''];
    if ($v['width'] <= 0 || $v['height'] <= 0) $no('enter both Width and Height, or none.'); if (!in_array($u, DESIGN_UNITS, true)) $no('choose the unit: Foot, Inch, cm or Metre.');
    return ['width' => (string)$v['width'], 'height' => (string)$v['height'], 'uom' => $u];
}
/* Item Name and Part of a job made from designs (owner, 29/12/2026: "need edit option of Item Name and Part also if Selected Step data are not completed. only Designer and Admin can Change ... in edit need reason"; his example: 3mm becomes 5mm after the job is made).
   Who: an Admin, and the Designer of that job, the one of its designs, as the form shows it (djMay). Like every save it needs Add or Edit, in Design or in Projects.
   When: the item as long as nothing is completed in the ticked steps of its parts, a part as long as nothing is completed in its own. What is only assigned holds nothing. A part that is taken out takes its open assignments along (djStepOff).
   The form names what it changed: change = {reason, items: {src: the item when the form was opened}, parts: [src, ...]}. An item that is not named stays as it is, so a form that was open for long never turns back what somebody else changed.
   The design and the quotation keep the old name; the bill follows the job (djChanged). */
function djDesigner(array $j): bool {
    global $user; $me = (string)($user['id'] ?? ''); $ds = []; foreach (array_keys(djSrcs((array)($j['items'] ?? []))) as $s) $ds[djParse($s)[0]] = 1; if ($me === '' || !$ds) return false;
    $w = writeRights(); if ($w !== null && !array_filter($w, fn($k) => str_starts_with((string)$k, 'design.') || str_starts_with((string)$k, 'projects.'))) return false;
    $who = []; foreach (array_keys($ds) as $d) if (($x = (string)((document('designs', (string)$d) ?? [])['designer'] ?? '')) !== '') $who[$x] = 1;
    return $who ? isset($who[$me]) : ($j['designer'] ?? '') === $me;
}
function djMay(array $j): bool { return djSrcs((array)($j['items'] ?? [])) && (canManageUsers() || djDesigner($j)); }
/* The Designer saves the form Edit Job of their own job also without a screen of Projects; nothing else on the job. The status is worked out by the app after the save. */
function djWork(string $path, string $id, string $action, array $d): bool {
    if ($path !== 'jobs' || $action !== 'update' || array_diff(array_keys($d), ['date', 'designer', 'items', 'lid_seq', 'change', 'drop_steps', 'status', 'updatedAt']) || (isset($d['status']) && !in_array($d['status'], ['Pending', 'In Progress', 'Completed'], true))) return false;
    $j = document('jobs', $id); return $j && ($j['status'] ?? '') !== 'Canceled' && (!isset($d['date']) || $d['date'] === ($j['date'] ?? '')) && djDesigner($j);
}
const DJ_SENT = 'it is on a delivery challan';
/* What holds a name: [part or item => "5 completed in Printing"]. An item in Quality Check or on a challan is named by its own number. The assignments are locked, so nothing is entered for them meanwhile. Old Assembly entries hold nothing. */
function djDone(string $id): array {
    $o = []; foreach (query("SELECT id FROM umang_documents WHERE collection_path='job_assign' AND body LIKE ? ORDER BY id", ['%"' . $id . '"%'])->fetchAll(PDO::FETCH_COLUMN) as $aid) {
        $a = document('job_assign', (string)$aid, true); if (!$a || ($a['job_id'] ?? '') !== $id || ($a['stage'] ?? '') === 'Assembly' || (float)($a['completed'] ?? 0) <= 1e-6) continue; $q[$a['lid'] ?? ''][$a['stage'] ?? ''] = ($q[$a['lid'] ?? ''][$a['stage'] ?? ''] ?? 0) + (float)$a['completed'];
    }
    foreach ($q ?? [] as $l => $s) $o[(string)$l] = round(reset($s), 3) . ' completed in ' . array_key_first($s);
    foreach (rcLike2('qc', $id) as $r) if (($r['job_id'] ?? '') === $id && (float)($r['passed'] ?? 0) + (float)($r['hold'] ?? 0) + (float)($r['rejected'] ?? 0) > 1e-6) $o['#' . ($r['lid'] ?? '')] = 'Quality Check has started';
    foreach (rcLike2('dispatches', $id) as $d) foreach ((array)($d['items'] ?? []) as $x) if (($x['job_id'] ?? '') === $id) $o['#' . ($x['lid'] ?? '')] = DJ_SENT;
    return $o;
}
/* The parts of an item as [number, "name|pieces in 1 item"]. An item without parts is one part of its own name. */
function djParts(array $it): array {
    return array_map(fn($p) => [(string)($p['lid'] ?? ''), strtolower(preg_replace('/\s+/', ' ', trim((string)($p['name'] ?? '')))) . '|' . round(((float)($p['per'] ?? 1) ?: 1) * max(1, (float)($p['pcs'] ?? 1)), 6)], array_values((array)($it['parts'] ?? [])) ?: [['lid' => $it['lid'] ?? '']]);
}
/* After the checks: what the record of changes says about it, and what goes with the new name. A Work Order that is given keeps the old one until it is revised.
   A rate that was typed for the item in the draft proforma counts only for the item it was typed for ("item" on the rate, see djFit): 5mm is never billed with the rate of 3mm by itself. */
function djChanged(string $id, array $b, array $old, array $chg): array {
    if (empty($chg['did'])) return []; $o = ['Reason: ' . $chg['reason']]; $rate = $nos = $lids = []; $was = djSrcs((array)($old['items'] ?? [])); $now = djSrcs((array)($b['items'] ?? []));
    foreach ($chg['did'] as $src => $item) { $w = $was[$src]; if ($item) $rate[$src] = (string)($w['item_id'] ?? ''); $new = array_column(djParts($now[$src]), 1, 0); foreach (djParts($w) as [$l, $k]) if ($item || ($new[$l] ?? '') !== $k) $lids[$l] = 1; }
    $as = []; foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='job_assign' AND body LIKE ?", ['%"' . $id . '"%'])->fetchAll(PDO::FETCH_ASSOC) as $r) { $a = json_decode($r['body'], true); if (($a['job_id'] ?? '') === $id && isset($lids[$a['lid'] ?? ''])) $as[(string)$r['id']] = 1; }
    if ($as) foreach (query("SELECT body FROM umang_documents WHERE collection_path='work_orders' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN) as $raw) { $w = json_decode($raw, true); if (($w['status'] ?? '') === 'Issued') foreach ((array)($w['lines'] ?? []) as $l) if (($l['kind'] ?? '') === 'job_assign' && isset($as[$l['source_id'] ?? '']) && (float)($l['quantity'] ?? 0) > 0) $nos[(string)($w['no'] ?? '')] = 1; }
    if ($nos) ksort($nos, SORT_NATURAL);
    if ($nos) $o[] = 'Work Order ' . implode(', ', array_keys($nos)) . ' is already given and did not change: revise it.';
    if ($rate && ($r = document('project_rates', (string)($old['project_id'] ?? ''), true))) { $n = (array)($r['rates'] ?? []); $c = false; foreach ($rate as $src => $item) if (isset($n[$src]) && empty($n[$src]['item'])) { $n[$src]['item'] = $item; $c = true; } if ($c) vfPut('project_rates', (string)$old['project_id'], array_merge($r, ['rates' => (object)$n])); }
    return $o;
}
/* Called for every job that is saved. True when the job is made from design rows. $chg: what the form says about Item Name and Part; its "did" names the rows where one of them was changed (true: the item). */
function djCheckJob(string $id, array &$b, ?array $old, array &$chg = []): bool {
    $items = array_values((array)($b['items'] ?? [])); $now = djSrcs($items); $was = djSrcs((array)($old['items'] ?? []));
    $chg = ['reason' => mb_substr(trim((string)preg_replace('/\s+/u', ' ', is_scalar($chg['reason'] ?? null) ? (string)$chg['reason'] : '')), 0, 500), 'items' => array_filter((array)($chg['items'] ?? []), 'is_string'), 'parts' => array_filter((array)($chg['parts'] ?? []), 'is_string'), 'did' => []];
    if ($was) $b['designer'] = $old['designer'] ?? ''; // it comes from the design and stays
    if (!$now) { if ($was && ($b['status'] ?? '') !== 'Canceled') businessError('A job made from designs keeps at least one design. Cancel the job instead.'); return false; }
    if (($b['status'] ?? '') === 'Canceled' || ($old && ($old['status'] ?? '') !== 'Canceled' && ($b['items'] ?? null) == ($old['items'] ?? null))) return true;
    if (!empty($b['rework'])) businessError('A free rework job is not made from approved designs.');
    if (count($now) !== count($items)) businessError('A job made from designs has only designs in it. Make another job for the other items.');
    if (count($items) > 1000) businessError('One job can have at most 1000 designs.');
    $new = $old && ($old['status'] ?? '') === 'Canceled' ? array_keys($now) : array_keys(array_diff_key($now, $was)); $rows = djTake($new, (string)($b['project_id'] ?? ''), $id);
    $dc = null; $challan = function () use (&$dc, $id): string { // what stops a change: the first challan that has something of this job
        if ($dc === null) { $dc = ''; foreach (rcLike2('dispatches', $id) as $d) foreach ((array)($d['items'] ?? []) as $x) if ($dc === '' && ($x['job_id'] ?? '') === $id) $dc = 'a delivery challan is made for this job' . (($d['no'] ?? '') !== '' ? ' (' . $d['no'] . ')' : '') . ', so its '; }
        return $dc;
    };
    foreach ($items as &$it) {
        $src = (string)$it['src']; $l = $rows[$src] ?? null; $w = $was[$src] ?? null; if (($it['type'] ?? '') !== 'Production') businessError('A designed item is always Production.'); $in = $it;
        foreach (['item_id', 'description', 'location', 'uom'] as $f) $it[$f] = trim((string)(($l ?? $w)[$f] ?? '')); foreach (['width', 'height'] as $f) $it[$f] = (string)(($l ?? $w)[$f] ?? '');
        // Size and quantity come from the design when the job is made. After that both may be changed as long as no challan has anything of this job (owner, 28/12/2026). The design keeps its own.
        $it['qty'] = (float)($l ?? $w)['qty']; if ($l) continue; $iid = $it['item_id']; $no = function (string $t) use ($iid): never { businessError((mName('items', $iid) ?: 'A design') . ': ' . $t); exit; };
        $to = trim((string)($in['item_id'] ?? '')); $item = isset($chg['items'][$src]) && $to !== $iid; $P0 = djParts($w); $P1 = djParts($it);
        if ($item || array_column($P0, 1) !== array_column($P1, 1)) {
            if (!($may ??= djMay($old))) $no('only the Designer of this job or an Admin can change Item Name and Part.');
            if ($item && $chg['items'][$src] !== $iid) $no('its Item Name was changed a moment ago. Open the job again.');
            if (!$item && !in_array($src, $chg['parts'], true)) $no('open the job again. A change of Part needs its Reason for Change.');
            $done ??= djDone($id); $what = $item ? 'its Item Name' : 'this Part'; $x = $done['#' . ($w['lid'] ?? '')] ?? ''; $open = canManageUsers() && $x !== DJ_SENT; // an Admin changes it also after its work, until a challan has it (djEditGuard)
            if ($x !== '' && !$open) $no($x . ', so ' . $what . ' can\'t be changed.');
            $new = array_column($P1, 1, 0); if (!$open) foreach ($P0 as [$l0, $k0]) if (($x = $done[$l0] ?? '') !== '' && ($item || ($new[$l0] ?? '') !== $k0)) $no($x . ', so ' . $what . ' can\'t be changed.');
            if ($item) {
                $n = document('masters/part-names/rows', $to); if (!$n || ($n['status'] ?? '') === 'Inactive' || ($n['category'] ?? '') === 'Charge') $no('choose the new Item Name from the list.');
                if ((($paid ??= pfBilled('"' . ($old['project_id'] ?? '') . '"'))[$src] ?? 0) > PF_TOL) $no('it is on a proforma invoice, so its Item Name can\'t be changed. Cancel that proforma first.'); $it['item_id'] = $to;
            }
            if ($chg['reason'] === '') $no('enter the Reason for Change.'); $chg['did'][$src] = $item;
        }
        if ($size = djNewSize($in, $w, $no)) { if ($challan() !== '') $no($challan() . 'size can\'t be changed.'); $it = $size + $it; }
        $q = $in['qty'] ?? null; if ($q === null || abs((float)$q - $it['qty']) < 1e-6) continue; if (!is_numeric($q) || !is_finite((float)$q) || (float)$q <= 0) $no('enter a quantity above 0.');
        if ($challan() !== '') $no($challan() . 'quantity can\'t be changed. Make a new job for more.'); $it['qty'] = round((float)$q, 3);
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
/* A rate per sq. ft. counts only for an item with a size, one per running inch only for an item in that unit with a height or a width. Every item can have a rate per piece (or per its unit).
   A saved rate with "item" was typed before the Item Name was changed in the job: it counts only for that item (djChanged). */
function djSized(array $it): bool { return (float)($it['width'] ?? 0) > 0 && (float)($it['height'] ?? 0) > 0 && isset(DJ_AREA[strtolower(trim((string)($it['uom'] ?? '')))]); }
function djFit(?array $r, array $it): ?array { $p = $r['per'] ?? ''; return $r && (empty($r['item']) || $r['item'] === ($it['item_id'] ?? '')) && ($p === 'area' ? djSized($it) : ($p === 'inch' ? perInch($it) : true)) ? $r : null; }
function djBase(array $it, array $r): float {
    $q = (float)$it['qty']; if (($r['per'] ?? '') === 'area') $q *= (float)$it['width'] * (float)$it['height'] * (DJ_AREA[strtolower(trim((string)$it['uom']))] ?? 0);
    if (($r['per'] ?? '') === 'inch') $q *= max((float)($it['height'] ?? 0), (float)($it['width'] ?? 0));
    return round($q * (float)$r['rate'] * (1 - min(100, max(0, (float)($r['disc'] ?? 0))) / 100), 2);
}
/* The rate of an item in the approved quotations of the project; null when it is not there or there are two different ones. A rate per running inch is only for an item in Running Inch, and such an item takes no other.
   A typed item takes a rate without a size only when it is counted in the same unit; one per Sq. Ft also for a size. */
function djAuto(string $pid, bool $any = false): callable { // $any: also of a quotation that is not approved now
    $by = $unit = []; foreach (pfQuotations($pid) as $q) if ((($q['status'] ?? '') === 'Approved' || ($any && ($q['status'] ?? '') !== 'Canceled')) && ($q['mode'] ?? '') !== 'upload') foreach ((array)($q['items'] ?? []) as $it) {
        if (($it['kind'] ?? '') === 'charge' || !((float)($it['rate'] ?? 0) > 0) || empty($it['item_id'])) continue; $run = perInch($it);
        $sized = (float)($it['width'] ?? 0) > 0 && (float)($it['height'] ?? 0) > 0 && isset(DJ_AREA[strtolower(trim((string)($it['uom'] ?? '')))]);
        $r = ['rate' => (float)$it['rate'], 'per' => $run ? 'inch' : ($sized ? 'area' : 'piece'), 'disc' => (float)($it['disc_pct'] ?? 0), 'gst' => (string)(float)($it['gst_pct'] ?? 0)]; $n = djName((string)$it['item_id']); $k = json_encode($r); $by[(int)$run][$n][$k] = $r; $unit[(int)$run][$n][$k][djCounts($it)] = 1;
    }
    return function (array $it, string $src) use ($by, $unit): ?array {
        $n = djName((string)($it['item_id'] ?? '')); $i = (int)perInch($it); $l = $n === '' ? [] : ($by[$i][$n] ?? []); if (count($l) !== 1) return null; $k = array_key_first($l); $r = $l[$k];
        if ($r['per'] !== 'piece' || !djTyped($src)) return $r; $u = $unit[$i][$n][$k]; $c = djCounts($it); return isset($u[$c]) ? $r : (djSized($it) && isset($u['sqft']) ? ['per' => 'area'] + $r : null);
    };
}
/* The items of older jobs that still name a line of a quotation get their own name and are then billed from the job, like every typed item. The amount stays the same: the rate comes from the quotation by the name of the
   item; where it would not (two rates for one name, an old amount) the rate of that line is saved for the item. Left as they are: what is on a proforma, credited, returned or waived, jobs of a canceled order, free rework,
   and an item whose amount could not be kept. Returns the records as they were. */
function djUnlink(array $pids): array {
    $save = [];
    foreach (array_unique(array_filter(array_map('strval', $pids))) as $pid) {
        $p = document('projects', $pid); if (!$p || !empty($p['order_canceled'])) continue; $jobs = []; $busy = null;
        foreach (query("SELECT id FROM umang_documents WHERE collection_path='jobs' AND body LIKE ? ORDER BY id", ['%"' . $pid . '"%'])->fetchAll(PDO::FETCH_COLUMN) as $jid) {
            $j = document('jobs', (string)$jid, true); if (!$j || ($j['project_id'] ?? '') !== $pid || ($j['status'] ?? '') === 'Canceled' || !empty($j['short_close']) || !empty($j['rework'])) continue;
            if (array_filter((array)($j['items'] ?? []), fn($x) => ($x['src'] ?? '') !== '' && !djOwn((string)$x['src']))) $jobs[(string)$jid] = $j;
        }
        if (!$jobs) continue; $busy = pfBilled('"' . $pid . '"') + pfCredited($pid) + pfWaived($pid); foreach (rcLike2('sales_returns', $pid) as $r) if (($r['status'] ?? '') === 'Active') foreach ((array)($r['items'] ?? []) as $x) $busy[(string)($x['src'] ?? '')] = 1;
        $auto = djAuto($pid, true); $rates = document('project_rates', $pid, true); $new = (array)($rates['rates'] ?? []); $Q = [];
        foreach ($jobs as $jid => $j) {
            $b = $j; $log = array_values((array)($j['unlinked'] ?? []));
            foreach ((array)$j['items'] as $i => $it) {
                $src = (string)($it['src'] ?? ''); if ($src === '' || djOwn($src) || isset($busy[$src]) || empty($it['item_id']) || !((float)($it['qty'] ?? 0) > 0)) continue;
                [$qid, $lk] = array_pad(explode(':', $src, 2), 2, ''); $Q[$qid] ??= pfLines(document('quotations', $qid) ?? []); $l = $Q[$qid][$lk] ?? null; $own = 'J:' . bin2hex(random_bytes(8));
                if ($l && (float)($l['base'] ?? 0) > 0 && (float)($l['qty'] ?? 0) > 0) {
                    $want = (float)$l['base'] / (float)$l['qty'] * (float)$it['qty']; $same = fn($r) => $r && djFit($r, $it) && abs(djBase($it, $r) - $want) <= PF_TOL;
                    if (!$same($auto($it, $own))) { $pin = null;
                        foreach (['inch', 'area', 'piece'] as $per) { $r = ['rate' => (float)($l['rate'] ?? 0), 'per' => $per, 'disc' => (float)($l['disc_pct'] ?? 0), 'gst' => (string)(float)($l['gst_pct'] ?? 0)]; if ($r['rate'] > 0 && $same($r)) { $pin = $r; break; } }
                        if (!$pin) { error_log('Umang: an item of job ' . $jid . ' keeps its quotation'); continue; } $new[$own] = $pin;
                    }
                }
                $b['items'][$i]['src'] = $own; $log[] = ['lid' => (string)($it['lid'] ?? ''), 'was' => $src, 'now' => $own];
            }
            if ($b != $j) { $save[] = ['path' => 'jobs', 'id' => $jid, 'body' => $j]; $b['unlinked'] = $log; vfPut('jobs', $jid, $b); }
        }
        if ($new != (array)($rates['rates'] ?? [])) { $save[] = ['path' => 'project_rates', 'id' => $pid, 'body' => $rates]; vfPut('project_rates', $pid, array_merge((array)$rates, ['project_id' => $pid, 'rates' => (object)$new])); }
    }
    return $save;
}
/* Once only, for all projects. The backup is written before anything is kept. */
function djUnlinkOnce(string $dir): array {
    $pids = []; foreach (query("SELECT body FROM umang_documents WHERE collection_path='jobs'")->fetchAll(PDO::FETCH_COLUMN) as $raw) { $j = json_decode($raw, true); foreach ((array)($j['items'] ?? []) as $x) if (($x['src'] ?? '') !== '' && !djOwn((string)$x['src'])) $pids[(string)($j['project_id'] ?? '')] = 1; }
    $save = djUnlink(array_map('strval', array_keys($pids))); if (!$save) return ['at' => gmdate('c'), 'jobs' => 0];
    $file = $dir . '/umang-old-jobs-backup-' . gmdate('Ymd-His') . '.json'; $txt = ''; foreach ($save as $r) $txt .= json_encode($r, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
    if (file_put_contents($file, $txt) !== strlen($txt) || file_get_contents($file) !== $txt) throw new RuntimeException('The backup could not be saved, so no job was changed.'); @chmod($file, 0600);
    return ['at' => gmdate('c'), 'backup' => basename($file), 'jobs' => count(array_filter($save, fn($r) => $r['path'] === 'jobs'))];
}

/* Who may change what in a job on which work has started (owner, 26/12/2026: "Admin can change anything of that job according to next step"). The form shows the same; here it is made sure.
   Started: the quantity not below what is given or done, what has work stays. An Admin may also change the item, the size after delivery, and add steps. After Quality Check parts and steps stay. Old Assembly entries hold nothing (owner, 28/12/2026).
   An Admin may also take off a step that is assigned while nothing of it is done (owner, 26/12/2026): $drop holds the steps the form asked about, "<part>|<step>". Their assignments go; returns what to write in the record of changes.
   In a job made from designs its Designer may do the same as an Admin with the steps and parts (owner, 29/12/2026), and both may take out a part and change its pieces while nothing of it is done: djCheckJob has looked at that already.
   As long as no delivery challan has the item ($open), an Admin may change all of it, also after its steps are completed and Quality Check is done (owner, 29/12/2026: "need edit option of Job if Delivery challan not create"). What is taken off goes with its completed quantity, a step that $drop names and that is still there is made again, and when less is ready than Quality Check has seen, the item is checked again. Work on a Work Order stays, and so does what is on a proforma. */
function djEditGuard(string $id, array &$b, array $old, array $drop = []): array {
    if (($old['status'] ?? '') === 'Canceled') { if (($b['status'] ?? '') === 'Canceled' && ($b['items'] ?? null) != ($old['items'] ?? null)) businessError('A canceled job can\'t be changed.'); return []; }
    if (($b['status'] ?? '') === 'Canceled' || (!$drop && ($b['items'] ?? null) == ($old['items'] ?? null))) return []; // $drop: a step may be made again with nothing else changed
    $adm = canManageUsers(); if (!$adm && ($old['status'] ?? '') === 'Completed') businessError('Only an Admin can change a completed job.'); $own = djMay($old); $full = $adm || $own;
    $use = $done = $live = $qc = $hold = $sent = []; $f = fn($x) => (float)($x ?? 0);
    foreach (rcLike2('job_assign', $id) as $a) if (($a['job_id'] ?? '') === $id) { $k = $a['lid'] ?? ''; $s = $a['stage'] ?? ''; $use[$k][$s] = ($use[$k][$s] ?? 0) + (!empty($a['closed']) ? $f($a['completed'] ?? 0) : $f($a['qty'] ?? 0)); $done[$k][$s] = ($done[$k][$s] ?? 0) + $f($a['completed'] ?? 0); if (empty($a['closed'])) $live[$k][$s] = true; }
    foreach (rcLike2('qc', $id) as $r) if (($r['job_id'] ?? '') === $id) { $l = $r['lid'] ?? ''; $qc[$l] = ($qc[$l] ?? 0) + $f($r['passed'] ?? 0); $at = (string)($r['createdAt'] ?? ''); if ($at >= ($hold[$l][0] ?? '')) $hold[$l] = [$at, $f($r['hold'] ?? 0)]; }
    foreach (rcLike2('dispatches', $id) as $d) foreach ((array)($d['items'] ?? []) as $x) if (($x['job_id'] ?? '') === $id) $sent[$x['lid'] ?? ''] = ($sent[$x['lid'] ?? ''] ?? 0) + $f($x['qty'] ?? 0);
    if (!$use && !$qc && !$sent) return []; $said = [];
    $new = []; foreach ((array)($b['items'] ?? []) as $x) $new[(string)($x['lid'] ?? '')] = $x;
    $parts = function (array $it): array { $o = []; if (!empty($it['parts'])) foreach ($it['parts'] as $p) $o[(string)$p['lid']] = $p; elseif (($it['type'] ?? '') === 'Production' || (!isset($it['type']) && !empty($it['steps']))) $o[(string)$it['lid']] = ['lid' => $it['lid'], 'per' => 1, 'qty' => $it['qty'] ?? 0, 'steps' => array_values(array_diff((array)($it['steps'] ?? []), ['Assembly']))]; return $o; };
    $steps = function (array $p): array { $s = array_values((array)($p['steps'] ?? [])); sort($s); return $s; }; $num = fn($q) => rtrim(rtrim(number_format($q, 3, '.', ''), '0'), '.');
    $typeOf = fn($i) => $i['type'] ?? (!empty($i['steps']) ? 'Production' : 'Readymade');
    // How many items are ready for Quality Check with these parts: the lowest completed quantity of their steps.
    $ready = function (array $it) use ($parts, $typeOf, $f, &$done): float { $q = $f($it['qty'] ?? 0); $m = $typeOf($it) === 'Production' ? INF : $q; if ($m === INF) foreach ($parts($it) as $k => $p) foreach (array_diff((array)($p['steps'] ?? []), ['Assembly']) as $s) $m = min($m, ($done[$k][$s] ?? 0) / ($f($p['per'] ?? 1) ?: 1)); if ($m === INF) $m = $q; return floor($q) == $q ? floor($m + 1e-6) : $m; };
    foreach ((array)($old['items'] ?? []) as $w) {
        $l = (string)($w['lid'] ?? ''); $nm = (mName('items', $w['item_id'] ?? '') ?: 'An item') . ': '; $P = $parts($w); $made = max(($qc[$l] ?? 0) + ($hold[$l][1] ?? 0), $sent[$l] ?? 0);
        $x = $new[$l] ?? null; $open = $adm && ($sent[$l] ?? 0) <= 1e-6; $had = $made > 1e-6; foreach ($P as $k => $p) if (array_sum($use[$k] ?? []) > 1e-6) $had = true;
        $N0 = $x ? $parts($x) : []; $was = $ready($w);
        foreach ($P as $k => $p) foreach (array_intersect((array)($p['steps'] ?? []), (array)($N0[$k]['steps'] ?? [])) as $s) if (in_array($k . '|' . $s, $drop, true) && ($use[$k][$s] ?? 0) > 1e-6) { // unticked and ticked again: made again
            if (!$open) businessError($nm . 'a delivery challan is made for it, so ' . $s . ' stays as it is. Open the job again.'); $said[] = $nm . djStepOff($id, (string)$k, (string)$s, $nm, $drop, true, true); $use[$k][$s] = $done[$k][$s] = 0; }
        if ($open || ($full && $made <= 1e-6 && $x)) { foreach ($P as $k => $p) if (isset($N0[$k]) || $own || $open) foreach (array_diff((array)($p['steps'] ?? []), (array)($N0[$k]['steps'] ?? [])) as $s) { // a part that is taken out: all its steps
            osSet($b, $k . '|' . $s, 0); if (($use[$k][$s] ?? 0) <= 1e-6) continue; $said[] = $nm . djStepOff($id, (string)$k, (string)$s, $nm, $drop, $open); $use[$k][$s] = 0; } }
        if ($open && $made > 1e-6 && (!$x || (($r = $ready($x)) < min($made, $f($x['qty'] ?? 0)) - 1e-6 && $r < $was - 1e-6))) $said[] = $nm . djQcOff($id, $l, $nm, $num($made), $drop);
        if ($open && !$x) { unset($b['installer'][$l]); if (empty($b['installer'])) unset($b['installer']); continue; }
        $work = $open ? 0 : $made; $pu = [];
        foreach ($P as $k => $p) { $pu[$k] = 0; foreach ($use[$k] ?? [] as $s => $q) if ($s !== 'Assembly' && (!$open || !empty($live[$k][$s]))) $pu[$k] = max($pu[$k], $q); $u = $pu[$k] / ($f($p['per'] ?? 1) ?: 1); $work = max($work, floor($f($w['qty'])) == $f($w['qty']) ? ceil($u - 1e-6) : $u); }
        if ($open ? !$had : $work <= 1e-6) continue; if (!$x) businessError($nm . 'work has started on it, so it can\'t be removed.');
        if ($f($x['qty'] ?? 0) < $work - 1e-6) businessError($nm . 'the quantity can\'t be less than the ' . $num($work) . ' already assigned or done.');
        if (!$open && $typeOf($x) !== $typeOf($w)) businessError($nm . 'work has started on it, so its type can\'t be changed.');
        $item = ($x['item_id'] ?? '') !== ($w['item_id'] ?? ''); $size = false; foreach (['width', 'height', 'uom'] as $k) if (trim((string)($x[$k] ?? '')) !== trim((string)($w[$k] ?? ''))) $size = true;
        if (($w['src'] ?? '') !== '' && !djOwn((string)$w['src']) && ($item || $size)) businessError($nm . 'it is billed from the quotation, so its item, size and unit stay. Cancel that proforma first.');
        if (!$full && $item) businessError($nm . 'work has started on it, so only an Admin can change the item.'); if (!$adm && $size && ($sent[$l] ?? 0) > 0) businessError($nm . 'it is delivered, so only an Admin can change its size.');
        $N = $parts($x); if (!$open && $made > 1e-6 && array_keys($N) != array_keys($P)) businessError($nm . 'Quality Check has started, so parts can\'t be added or removed.');
        foreach ($P as $k => $p) { $np = $N[$k] ?? null; if (!$np) { if ($pu[$k] > 1e-6) businessError($nm . 'a part with work can\'t be removed.'); continue; }
            if (!$open && $made > 1e-6 && $steps($np) !== $steps($p)) businessError($nm . 'Quality Check has started, so the steps can\'t be changed.'); if ($pu[$k] <= 1e-6) continue;
            if (!$full && $steps($np) !== $steps($p)) businessError($nm . 'work has started on this part, so only an Admin can change its steps.'); foreach ($use[$k] ?? [] as $s => $q) if ($q > 1e-6 && $s !== 'Assembly' && !in_array($s, (array)$np['steps'], true)) businessError($nm . 'work is given for ' . $s . ', so this step can\'t be taken off.');
            $pc = max(1, $f($np['pcs'] ?? 1)) != max(1, $f($p['pcs'] ?? 1)); $per = abs(($f($np['per'] ?? 1) ?: 1) - ($f($p['per'] ?? 1) ?: 1)) > 0.001; if (!$open && ((!$own && $pc) || $per)) businessError($nm . 'work is given for a part, so its pieces in 1 item can\'t be changed.');
            // A Work Order counts pieces and is paid by them. In a job made from designs they are open while nothing of the part is completed (djCheckJob).
            if ($open && ($pc || $per) && ($per || !$own || array_sum($done[$k] ?? []) > 1e-6) && ($no = djOrdered($id, (string)$k)) !== null) businessError($nm . 'a part is on Work Order ' . $no . ', so its pieces in 1 item can\'t be changed.');
            if ($f($np['qty'] ?? 0) < $pu[$k] - 1e-6) businessError($nm . 'the quantity of a part can\'t be less than the ' . $num($pu[$k]) . ' already assigned.'); }
    }
    return $said;
}
/* The number of the Work Order that has work of this part; null when none has. */
function djOrdered(string $jid, string $lid): ?string {
    $ids = []; foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='job_assign' AND body LIKE ?", ['%"' . $jid . '"%'])->fetchAll(PDO::FETCH_ASSOC) as $r) { $a = json_decode($r['body'], true); if (($a['job_id'] ?? '') === $jid && ($a['lid'] ?? '') === $lid) $ids[] = (string)$r['id']; }
    foreach ($ids as $aid) foreach (rcLike2('work_orders', $aid) as $w) if (!in_array($w['status'] ?? '', ['Cancelled', 'Canceled'], true)) foreach ((array)($w['lines'] ?? []) as $l) if (($l['kind'] ?? '') === 'job_assign' && ($l['source_id'] ?? '') === $aid && (float)($l['quantity'] ?? 0) > 0) return (string)($w['no'] ?? '');
    return null;
}
/* Takes off one step of a part with everything assigned for it; only while no Work Order holds it, and nothing is done or ($open) the form asked about just this completed quantity. */
function djStepOff(string $jid, string $lid, string $stage, string $nm, array $drop, bool $open, bool $again = false): string {
    $who = $ids = []; $all = 0.0; foreach (query("SELECT id FROM umang_documents WHERE collection_path='job_assign' AND body LIKE ? ORDER BY id", ['%"' . $jid . '"%'])->fetchAll(PDO::FETCH_COLUMN) as $aid) {
        $a = document('job_assign', (string)$aid, true); if (!$a || ($a['job_id'] ?? '') !== $jid || ($a['lid'] ?? '') !== $lid || ($a['stage'] ?? '') !== $stage) continue; // locked, so no work or Work Order is saved for it meanwhile
        $c = (float)($a['completed'] ?? 0); $all += $c; if ($c > 1e-6 && !$open) businessError($nm . 'work is already done in ' . $stage . ', so this step can\'t be taken off.');
        foreach (rcLike2('work_orders', (string)$aid) as $w) if (!in_array($w['status'] ?? '', ['Cancelled', 'Canceled'], true)) foreach ((array)($w['lines'] ?? []) as $l) if (($l['kind'] ?? '') === 'job_assign' && ($l['source_id'] ?? '') === (string)$aid && (float)($l['quantity'] ?? 0) > 0) businessError($nm . $stage . ($c > 1e-6 ? ' is done on Work Order ' . ($w['no'] ?? '') . ', so this step can\'t be taken off.' : ' is on Work Order ' . ($w['no'] ?? '') . '. Cancel or revise that Work Order first.'));
        if (!in_array($lid . '|' . $stage, $drop, true)) businessError($nm . $stage . ' was assigned meanwhile. Open the job again.');
        $n = !empty($a['machine_id']) ? mName('machines', $a['machine_id']) : (!empty($a['vendor_id']) ? mName('vendors', $a['vendor_id']) : mNameOf((string)($a['assignee'] ?? ''))); $who[] = ($n ?: 'someone') . ' (' . (float)($a['qty'] ?? 0) . ($c > 1e-6 ? ', ' . round($c, 3) . ' completed' : '') . ')'; $ids[] = (string)$aid;
    }
    if ($all > 1e-6 && !in_array($lid . '|' . $stage . '|' . round($all, 3), $drop, true)) businessError($nm . 'work was entered in ' . $stage . ' meanwhile. Open the job again.');
    foreach ($ids as $aid) query("DELETE FROM umang_documents WHERE collection_path='job_assign' AND id=?", [$aid]);
    return $stage . ($again ? ' to be made again' : ' taken off') . ', it was assigned to ' . implode(', ', $who);
}
/* Takes back the Quality Check of an item that has to be made or checked again. */
function djQcOff(string $jid, string $lid, string $nm, string $n, array $drop): string {
    if (!in_array($lid . '|#qc|' . $n, $drop, true)) businessError($nm . 'Quality Check was entered meanwhile. Open the job again.'); $o = [];
    foreach (query("SELECT id FROM umang_documents WHERE collection_path='qc' AND body LIKE ? ORDER BY id", ['%"' . $jid . '"%'])->fetchAll(PDO::FETCH_COLUMN) as $qid) {
        $r = document('qc', (string)$qid, true); if (!$r || ($r['job_id'] ?? '') !== $jid || ($r['lid'] ?? '') !== $lid) continue; $d = explode('-', (string)($r['date'] ?? '')); $h = (float)($r['hold'] ?? 0);
        $o[(string)($r['createdAt'] ?? '') . $qid] = round((float)($r['passed'] ?? 0), 3) . ' passed' . ($h > 0 ? ', ' . round($h, 3) . ' on hold' : '') . (count($d) === 3 ? ' on ' . $d[2] . '/' . $d[1] . '/' . $d[0] : '') . (($m = mNameOf((string)($r['by'] ?? ''))) !== '' ? ' by ' . $m : ''); query("DELETE FROM umang_documents WHERE collection_path='qc' AND id=?", [(string)$qid]);
    }
    ksort($o); return 'Quality Check taken back (' . implode('; ', $o) . ')';
}
/* What was changed in a job, in words: shown in its View. Returns [] when nothing that people see has changed. */
function djEditText(array $b, array $old): array {
    $o = []; $nm = fn($x) => (mName('items', $x['item_id'] ?? '') ?: 'Item'); $v = fn($x) => trim((string)($x ?? '')) === '' ? 'empty' : trim((string)$x); $size = fn($x) => trim((string)($x['width'] ?? '')) === '' && trim((string)($x['height'] ?? '')) === '' ? '' : trim(($x['width'] ?? '') . ' x ' . ($x['height'] ?? ''));
    $key = fn($x) => (string)($x['lid'] ?? ''); $was = $now = []; foreach ((array)($old['items'] ?? []) as $x) $was[$key($x)] = $x; foreach ((array)($b['items'] ?? []) as $x) $now[$key($x)] = $x;
    // No work yet: the numbers are given again, so an item is known by its own name.
    $byS = []; foreach ($was as $k => $x) if (!empty($x['src'])) $byS[$x['src']] = $k; $pair = []; foreach ($now as $k => $x) { $m = $byS[$x['src'] ?? ''] ?? null; if ($m !== null && !in_array($m, $pair, true)) $pair[$k] = $m; }
    foreach ($now as $k => $x) if (!isset($pair[$k]) && isset($was[$k]) && !in_array($k, $pair, true)) $pair[$k] = $k;
    foreach ($now as $k => $x) { $w = isset($pair[$k]) ? $was[$pair[$k]] : null; $c = []; $n = $nm($w ?? $x);
        if (!$w) { $o[] = $n . ' added, quantity ' . (float)($x['qty'] ?? 0); continue; }
        if (($x['item_id'] ?? '') !== ($w['item_id'] ?? '')) $c[] = 'Item ' . $n . ' to ' . $nm($x);
        if ((float)($x['qty'] ?? 0) !== (float)($w['qty'] ?? 0)) $c[] = 'Quantity ' . (float)($w['qty'] ?? 0) . ' to ' . (float)($x['qty'] ?? 0); if ($size($x) !== $size($w)) $c[] = 'Size ' . $v($size($w)) . ' to ' . $v($size($x));
        foreach (['uom' => 'Unit', 'type' => 'Type', 'description' => 'Description', 'location' => 'Location'] as $f => $t) if (trim((string)($x[$f] ?? '')) !== trim((string)($w[$f] ?? ''))) $c[] = $t . ' ' . $v($w[$f] ?? '') . ' to ' . $v($x[$f] ?? '');
        $pt = fn($i) => implode('; ', array_map(fn($p) => trim((trim((string)($p['name'] ?? '')) ?: 'Part') . (trim((string)($p['width'] ?? '')) !== '' || trim((string)($p['height'] ?? '')) !== '' ? ' ' . ($p['width'] ?? '') . ' x ' . ($p['height'] ?? '') . ' ' . ($p['unit'] ?? '') : '') . ((float)($p['pcs'] ?? 1) > 1 ? ' (' . (float)$p['pcs'] . ' pcs in 1 item)' : '')) . ': ' . implode(', ', (array)($p['steps'] ?? [])), (array)($i['parts'] ?? [])));
        if (!empty($w['parts']) && $pt($x) !== $pt($w)) $c[] = 'Parts and steps ' . $v($pt($w)) . ' to ' . $v($pt($x)); if ($c) $o[] = $n . ': ' . implode(', ', $c); }
    foreach ($was as $k => $x) if (!in_array($k, $pair, true)) $o[] = $nm($x) . ' removed'; if (($b['designer'] ?? '') !== ($old['designer'] ?? '')) $o[] = 'Designer ' . $v(mNameOf((string)($old['designer'] ?? ''))) . ' to ' . $v(mNameOf((string)($b['designer'] ?? '')));
    return array_map(fn($t) => mb_substr($t, 0, 600), $o);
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
        if ($typed === null) { $typed = []; foreach (djItems($id) as [$s, $x, $no]) $typed[$s] = [$x, $no]; } // in a job: what the job says counts, also for a design
        if (djTyped($src) || isset($typed[$src])) { $l = $typed[$src][0] ?? null; $w = $l ? (mName('items', $l['item_id'] ?? '') ?: 'An item') . ' in Job ' . $typed[$src][1] . ': ' : ''; }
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
    if (($old['stage'] ?? $b['stage'] ?? '') === 'Fabrication' && ($old || !empty($b['from'])) && fabMay(fabProject($b))) return; // whoever may change the assignee of Fabrication may choose a vendor there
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
/* Change Assignee – Fabrication (owner, 26/12/2026): only the Admin, the Project Owner and Project Controller of that project, and a person with the tick of that name in Users
   (a field of its own; all screens ticked does not give it). The first assignment and the other steps are as before. The app has the same rule: U.mayFab. */
const FAB_NO = 'Only the Admin, the Project Owner or Project Controller, or a person with the right "Change Assignee – Fabrication" can change this.';
function fabProject(array $a): string { return (string)((document('jobs', (string)($a['job_id'] ?? '')) ?? [])['project_id'] ?? ''); }
function fabMay(string $pid): bool { global $user; return !empty($user['owner']) || ($user['change_fabrication'] ?? null) === true || canManageUsers() || osOwn($pid); }
/* The same for a change that comes from any other place: who has the work, and the rest of an assignment that goes to somebody else ("from"). */
function fabGuard(array $b, ?array $old): void {
    if (($old['stage'] ?? $b['stage'] ?? '') !== 'Fabrication') return; $k = ['machine_id', 'vendor_id', 'assignee']; $who = fn(array $x) => array_map(fn($f) => (string)($x[$f] ?? ''), $k);
    if (($old ? $who($b) !== $who($old) : !empty($b['from'])) && !fabMay(fabProject($b))) businessError(FAB_NO);
}
/* The item a part belongs to: "L1.2" is a part of "L1". */
function itemOfPart(array $j, string $lid): string { foreach ((array)($j['items'] ?? []) as $it) if ($it['lid'] === $lid || in_array($lid, array_column((array)($it['parts'] ?? []), 'lid'), true)) return (string)$it['lid']; return ''; }
/* Who has the work: the name of the machine, vendor or person. */
function asgWho(array $x): string { return !empty($x['machine_id']) ? mName('machines', $x['machine_id']) : (!empty($x['vendor_id']) ? mName('vendors', $x['vendor_id']) : mName('users', (string)($x['assignee'] ?? ''))); }
/* What is still pending of an assignment goes to another machine, team or vendor ($to: machine_id, vendor_id, assignee). What is made stays with the one who made it:
   that assignment is closed, and the rest goes on with the other as a new one ("from"), with the same target date. */
function asgMove(string $aid, array $a, array $to, string $note, string $now): void {
    global $user; $me = (string)$user['id']; $done = round((float)($a['completed'] ?? 0), 3); $left = round((float)$a['qty'] - $done, 3);
    $o = array_merge($a, ['updatedAt' => $now, 'upd_by' => $me, 'upd_at' => $now], $done > 0 ? ['qty' => $done, 'closed' => true] : $to + ['remarks' => trim(($a['remarks'] ?? '') . ($note !== '' ? "\nReassigned: " . $note : '')), 'reassigned' => array_merge((array)($a['reassigned'] ?? []), [['at' => $now, 'from' => asgWho($a), 'to' => asgWho($to), 'remarks' => $note]])]);
    validateOperations('job_assign', $aid, $o, $a); vfPut('job_assign', $aid, $o); osAfter($o, $a); if ($done <= 0) return;
    $n = ['job_id' => $a['job_id'], 'lid' => $a['lid'], 'stage' => $a['stage'], 'qty' => $left, 'date' => (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d')] + $to + ['target' => $a['target'] ?? '', 'remarks' => $note, 'completed' => 0, 'closed' => false, 'log' => [], 'from' => $aid, 'createdAt' => $now, 'updatedAt' => $now, 'rec_by' => $me, 'rec_at' => $now];
    $nid = bin2hex(random_bytes(12)); validateOperations('job_assign', $nid, $n, null); vfPut('job_assign', $nid, $n); osAfter($n, null);
}
/* The Installation Person & PPT chosen in a form: "u:<user>" or "v:<vendor>", never somebody who is Inactive. */
function instPick(string $x): array {
    [$t, $id] = [substr($x, 0, 2), substr($x, 2)]; $row = document($t === 'v:' ? 'masters/vendors/rows' : 'masters/users/rows', $id);
    if (!in_array($t, ['u:', 'v:'], true) || !$row || ($row['status'] ?? '') === 'Inactive') vfFail('Choose a user or vendor from the list.');
    return ['assignee' => $t === 'u:' ? $id : '', 'vendor_id' => $t === 'v:' ? $id : ''];
}
/* The form Change Assignee – Fabrication, in one save: another team or vendor for what is pending (machine_id or vendor_id), the Installation Person & PPT of the item ("u:<user>", "v:<vendor>" or "" for nobody), or both.
   installer of the job, "<item>" => assignee or vendor_id, by, at. Only this changes it. */
if ($action === 'jobtasks' && isset($input['change'])) {
    $aid = (string)$input['change']; $me = (string)$user['id']; $now = gmdate('Y-m-d\TH:i:s.v\Z'); $note = mb_substr(trim((string)($input['remarks'] ?? '')), 0, 2000); $did = false;
    txBegin(); $a = document('job_assign', $aid, true); $jid = (string)($a['job_id'] ?? ''); $j = $a ? document('jobs', $jid, true) : null;
    if (!$j || ($a['stage'] ?? '') !== 'Fabrication' || ($j['status'] ?? '') === 'Canceled') vfFail('This work is not there any more. Refresh the page.');
    if (!fabMay((string)($j['project_id'] ?? ''))) { txRollback(); reject(FAB_NO, 403); }
    $m = (string)($input['machine_id'] ?? ''); $v = $m !== '' ? '' : (string)($input['vendor_id'] ?? '');
    if (($m !== '' || $v !== '') && ($m !== (string)($a['machine_id'] ?? '') || $v !== (string)($a['vendor_id'] ?? '') || !empty($a['assignee']))) {
        if ($m !== '' && ((document('masters/machines/rows', $m) ?? [])['job_step'] ?? '') !== 'Fabrication') vfFail('Choose In House from the list.');
        if ($v !== '' && !document('masters/vendors/rows', $v)) vfFail('Choose a vendor from the list.');
        if (round((float)$a['qty'] - (float)($a['completed'] ?? 0), 3) <= 1e-6 || !empty($a['closed'])) vfFail('No pending quantity to reassign. Refresh the page.');
        asgMove($aid, $a, ['machine_id' => $m, 'vendor_id' => $v, 'assignee' => ''], $note, $now); $did = true;
    }
    if (array_key_exists('inst', $input)) {
        $j = document('jobs', $jid, true); $k = itemOfPart($j, (string)$a['lid']); $x = (string)$input['inst']; $was = $j['installer'][$k] ?? []; if ($k === '') vfFail('This item is not in the job any more. Refresh the page.');
        if ($x !== (!empty($was['vendor_id']) ? 'v:' . $was['vendor_id'] : (!empty($was['assignee']) ? 'u:' . $was['assignee'] : ''))) {
            if ($x === '') unset($j['installer'][$k]); else $j['installer'][$k] = instPick($x) + ['by' => $me, 'at' => $now];
            if (empty($j['installer'])) unset($j['installer']); $j['updatedAt'] = $now; vfPut('jobs', $jid, $j); $did = true;
        }
    }
    if (!$did) vfFail('Choose In House, a vendor or the Installation Person & PPT.');
    txCommit(); reply(['ok' => true]);
}
/* Change Assignee in Bulk (owner, 28/12/2026): the ticked rows of one Pending list (Printing, Laser, Fabrication, Cutting) in one save, all of them or none. Each row moves as with its own Change button (asgMove).
   Not moved, and named in the answer (held): a vendor's work that is on a Work Order, because that paper would still show the old vendor; its quantity is cancelled there first.
   A row that the chosen one has already (same), or that was finished or deleted meanwhile (gone), stays as it is. inst, only for Fabrication: the Installation Person & PPT of the items of these rows, also of those on a Work Order.
   Who may: for Fabrication the rule of fabMay; for the other steps whoever may change an assignment (Add or Edit in Projects), and a vendor only by the rule of osMay. */
if ($action === 'jobtasks' && isset($input['change_many'])) {
    $stage = (string)($input['stage'] ?? ''); $fab = $stage === 'Fabrication'; $me = (string)$user['id']; $now = gmdate('Y-m-d\TH:i:s.v\Z'); $note = mb_substr(trim((string)($input['remarks'] ?? '')), 0, 2000);
    $ids = array_values(array_unique(array_map('strval', array_filter((array)$input['change_many'], 'is_scalar')))); sort($ids, SORT_STRING);
    if (!$fab && (!permittedWrite('job_assign') || !permitsChange('job_assign', ['stage' => $stage]))) reject('You may only view here. Ask the administrator for the right to add or change.', 403);
    $part = !$fab && partUser() ? partNow()['job_assign'] : null; // Data: Own only
    txBegin(); if (!$ids || count($ids) > 1000) vfFail('Tick between 1 and 1000 tasks.'); if ($stage === '' || $stage === 'Assembly') vfFail('Choose a step.');
    $A = []; foreach ($ids as $id) $A[$id] = document('job_assign', $id, true); // locked first, so no work and no Work Order is saved for them meanwhile
    $m = (string)($input['machine_id'] ?? ''); $v = $m !== '' ? '' : (string)($input['vendor_id'] ?? ''); $x = $fab ? (string)($input['inst'] ?? '') : ''; $to = $m === '' && $v === '' ? null : ['machine_id' => $m, 'vendor_id' => $v, 'assignee' => ''];
    if (!$to && $x === '') vfFail($fab ? 'Choose In House, a vendor or the Installation Person & PPT.' : 'Choose a machine or a vendor.');
    $row = $m !== '' ? document('masters/machines/rows', $m) : ($v !== '' ? document('masters/vendors/rows', $v) : []);
    if ($m !== '' && ($row['job_step'] ?? '') !== $stage || $to && (!$row || ($row['status'] ?? '') === 'Inactive')) vfFail($v !== '' ? 'Choose a vendor from the list.' : ($fab ? 'Choose In House from the list.' : 'Choose a machine of this step.'));
    $who = $x === '' ? null : instPick($x); $J = $may = $go = $items = $held = []; $same = $gone = $set = 0;
    foreach ($A as $id => $a) {
        if ($a && ($a['stage'] ?? '') !== $stage) vfFail('This list has changed. Refresh the page.');
        $jid = (string)($a['job_id'] ?? ''); $j = $a ? ($J[$jid] ??= document('jobs', $jid) ?? []) : []; $k = $j ? itemOfPart($j, (string)$a['lid']) : ''; $pid = (string)($j['project_id'] ?? '');
        $it = null; foreach ((array)($j['items'] ?? []) as $i) if ((string)$i['lid'] === $k) $it = $i;
        if (!$it || !empty($it['cancel']) || ($j['status'] ?? '') === 'Canceled' || !empty($a['closed']) || round((float)$a['qty'] - (float)($a['completed'] ?? 0), 3) <= 1e-6) { $gone++; continue; }
        if ($fab ? !($may[$pid] ??= fabMay($pid)) : $part !== null && !isset($part[$id])) { txRollback(); reject($fab ? FAB_NO : 'This record is not in your part. Contact the administrator.', 403); }
        if ($who) $items[$jid][$k] = 1;
        if ($to && $m === (string)($a['machine_id'] ?? '') && $v === (string)($a['vendor_id'] ?? '') && empty($a['assignee'])) $same++; elseif ($to) $go[$id] = $a;
    }
    if (array_filter($go, fn($a) => !empty($a['vendor_id']) && empty($a['machine_id']))) foreach (vfRows('work_orders') as $w) if (!in_array($w['status'] ?? '', ['Cancelled', 'Canceled'], true)) foreach ((array)($w['lines'] ?? []) as $l) {
        $id = (string)($l['source_id'] ?? ''); if (($l['kind'] ?? '') !== 'job_assign' || !isset($go[$id]) || (float)($l['quantity'] ?? 0) <= 0 || !empty($go[$id]['machine_id']) || vfVendor((string)($go[$id]['vendor_id'] ?? '')) !== ($w['vendor_id'] ?? '')) continue;
        $held[] = ['id' => $id, 'wo' => (string)($w['no'] ?? '')]; unset($go[$id]);
    }
    foreach ($go as $id => $a) asgMove((string)$id, $a, $to, $note, $now);
    foreach ($items as $jid => $ks) { // after the moves, which may also write on the job
        $j = document('jobs', (string)$jid, true); $c = 0;
        foreach (array_keys($ks) as $k) { $was = $j['installer'][$k] ?? []; if (($was['assignee'] ?? '') === $who['assignee'] && ($was['vendor_id'] ?? '') === $who['vendor_id']) continue; $j['installer'][$k] = $who + ['by' => $me, 'at' => $now]; $c++; }
        if ($c) { $j['updatedAt'] = $now; vfPut('jobs', (string)$jid, $j); $set += $c; }
    }
    if (!$go && !$set) vfFail($held ? 'This work is on a Work Order, so it stays with its vendor. Cancel that quantity in the Work Order first.' : ($same || $items ? 'This work is already with the one you chose.' : 'This work is finished or not there any more. Refresh the page.'));
    txCommit(); reply(['ok' => true, 'moved' => count($go), 'inst' => $set, 'same' => $same, 'gone' => $gone, 'held' => $held]);
}
/* A delivery challan with Installation Required gives the installation of an item to its Installation Person & PPT by itself: that one installs and makes the PPT. Items without one wait in Assign Installation, as before.
   The target date is that of the project, but never before the challan. */
function instAuto(string $did, array $d): void {
    global $user; if (empty($d['installation'])) return; $sum = []; $p = null; $now = gmdate('Y-m-d\TH:i:s.v\Z'); $date = (string)($d['date'] ?? '');
    foreach ((array)($d['items'] ?? []) as $x) if (($x['install'] ?? true) !== false && (float)($x['qty'] ?? 0) > 0) { $k = ($x['job_id'] ?? '') . '|' . ($x['lid'] ?? ''); $sum[$k] = round(($sum[$k] ?? 0) + (float)$x['qty'], 3); }
    foreach ($sum as $k => $q) {
        [$jid, $lid] = explode('|', $k, 2); $w = (document('jobs', $jid) ?? [])['installer'][$lid] ?? []; $v = (string)($w['vendor_id'] ?? ''); $u = $v === '' ? (string)($w['assignee'] ?? '') : ''; if ($v === '' && $u === '') continue;
        $row = document($v !== '' ? 'masters/vendors/rows' : 'masters/users/rows', $v !== '' ? $v : $u); if (!$row || ($row['status'] ?? '') === 'Inactive') continue; // somebody who has left: it waits in Assign Installation
        $p ??= document('projects', (string)($d['project_id'] ?? '')) ?? [];
        $b = ['dispatch_id' => $did, 'job_id' => $jid, 'lid' => $lid, 'project_id' => $d['project_id'] ?? '', 'customer_id' => ($d['customer_id'] ?? '') ?: ($p['customer_id'] ?? ''), 'qty' => $q, 'done' => 0, 'closed' => false, 'assignee' => $u, 'vendor_id' => $v, 'ppt_by' => $u, 'ppt_vendor' => $v, 'date' => $date, 'target' => max($date, (string)($p['due'] ?? '')), 'remarks' => '', 'log' => [], 'by_itself' => true, 'createdAt' => $now, 'updatedAt' => $now, 'rec_by' => $user['id'], 'rec_at' => $now];
        $iid = bin2hex(random_bytes(12)); checkInstallation($iid, $b, null); vfPut('installations', $iid, $b);
    }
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
