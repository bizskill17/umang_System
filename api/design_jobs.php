<?php
/* Jobs made from approved designs, their rates and what may be billed of them (owner, 25/12/2026: "Whatever is designed, the same itself is produced").
   A job item made from a design row carries src "D:<design>:<row>". Item, location, size and quantity come from that row, never from the form.
   Rates are kept for each project in project_rates: rates[src] = {rate, per: 'area' or 'piece', disc, gst}. Without one, the rate of the same item in the approved quotation counts, if there is only one. */
if (!defined('UMANG_VENDOR_FINANCE')) { http_response_code(404); exit; }
const DJ_AREA = ['foot' => 1, 'inch' => 1 / 144, 'cm' => 1 / 900, 'metre' => 10.7639];

function rcLike2(string $path, string $id): array { $o = []; foreach (query('SELECT body FROM umang_documents WHERE collection_path=? AND body LIKE ?', [$path, '%"' . $id . '"%'])->fetchAll(PDO::FETCH_COLUMN) as $raw) $o[] = json_decode($raw, true); return $o; }
function djParse(string $src): ?array { return preg_match('/^D:([a-zA-Z0-9_-]{1,96}):(\d{1,6})$/D', $src, $m) ? [$m[1], $m[2]] : null; }
function djSrcs(array $items): array { $o = []; foreach ($items as $it) if (djParse((string)($it['src'] ?? ''))) $o[(string)$it['src']] = $it; return $o; }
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
/* Every design row of the project that is in a job, as a line that can be billed. An order that was canceled later keeps the line with its first quantity. */
function djLines(string $pid): array {
    static $memo = []; if (isset($memo[$pid])) return $memo[$pid]; $o = []; if ($pid === '') return $o;
    foreach (rcLike2('jobs', $pid) as $j) if (($j['project_id'] ?? '') === $pid && (($j['status'] ?? '') !== 'Canceled' || !empty($j['short_close'])))
        foreach (djSrcs((array)(($j['short_close'] ?? [])['items'] ?? $j['items'] ?? [])) as $src => $it) $o[$src] = ['kind' => '', 'item_id' => $it['item_id'] ?? '', 'description' => $it['description'] ?? '', 'width' => $it['width'] ?? '', 'height' => $it['height'] ?? '', 'uom' => $it['uom'] ?? '', 'qty' => (float)($it['qty'] ?? 0)];
    if (!$o) return $memo[$pid] = $o;
    $saved = (array)((document('project_rates', $pid) ?? [])['rates'] ?? []); $auto = djAuto($pid);
    foreach ($o as $src => &$it) { $r = $saved[$src] ?? $auto($it['item_id']); $it['rated'] = (bool)$r; $it['rate'] = $r['rate'] ?? ''; $it['per'] = $r['per'] ?? ''; $it['disc_pct'] = $r['disc'] ?? ''; $it['gst_pct'] = $r['gst'] ?? '0'; $it['base'] = $r ? djBase($it, $r) : 0.0; }
    unset($it); return $memo[$pid] = $o;
}
function djBase(array $it, array $r): float {
    $q = (float)$it['qty']; if (($r['per'] ?? '') === 'area') $q *= (float)$it['width'] * (float)$it['height'] * (DJ_AREA[strtolower(trim((string)$it['uom']))] ?? 0);
    return round($q * (float)$r['rate'] * (1 - min(100, max(0, (float)($r['disc'] ?? 0))) / 100), 2);
}
/* The rate of an item in the approved quotations of the project; null when it is not there or there are two different ones. */
function djAuto(string $pid): callable {
    $name = function (string $id): string { static $m = []; return $m[$id] ??= strtolower(preg_replace('/\s+/', ' ', trim((string)((document('masters/part-names/rows', $id) ?? document('masters/items/rows', $id) ?? [])['name'] ?? '')))); };
    $by = []; foreach (pfQuotations($pid) as $q) if (($q['status'] ?? '') === 'Approved' && ($q['mode'] ?? '') !== 'upload') foreach ((array)($q['items'] ?? []) as $it) {
        if (($it['kind'] ?? '') === 'charge' || !((float)($it['rate'] ?? 0) > 0) || empty($it['item_id'])) continue;
        $sized = (float)($it['width'] ?? 0) > 0 && (float)($it['height'] ?? 0) > 0 && isset(DJ_AREA[strtolower(trim((string)($it['uom'] ?? '')))]);
        $r = ['rate' => (float)$it['rate'], 'per' => $sized ? 'area' : 'piece', 'disc' => (float)($it['disc_pct'] ?? 0), 'gst' => (string)(float)($it['gst_pct'] ?? 0)]; $by[$name((string)$it['item_id'])][json_encode($r)] = $r;
    }
    return fn(string $item): ?array => ($n = $name($item)) !== '' && count($by[$n] ?? []) === 1 ? reset($by[$n]) : null;
}
/* Quantity of each design row that can be billed: delivered, and also installed where the challan says installation; less goods returned for credit. */
function djReady(string $pid): array {
    $o = []; $jobs = [];
    foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='dispatches' AND body LIKE ?", ['%"' . $pid . '"%'])->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $d = json_decode($r['body'], true); if (($d['project_id'] ?? '') !== $pid) continue; $wait = !empty($d['installation']) && empty($d['install_cert']); $done = [];
        if ($wait) foreach (rcLike2('installations', $r['id']) as $i) if (($i['dispatch_id'] ?? '') === $r['id']) $done[$i['job_id'] . '|' . $i['lid']] = ($done[$i['job_id'] . '|' . $i['lid']] ?? 0) + (float)($i['done'] ?? 0);
        foreach ((array)($d['items'] ?? []) as $x) {
            $j = $jobs[$x['job_id']] ??= document('jobs', (string)$x['job_id']) ?? []; $src = ''; foreach ((array)($j['items'] ?? []) as $it) if ($it['lid'] === $x['lid']) $src = (string)($it['src'] ?? ''); if (!djParse($src)) continue;
            $q = (float)$x['qty']; if ($wait && ($x['install'] ?? true) !== false) { $k = $x['job_id'] . '|' . $x['lid']; $q = min($q, $done[$k] ?? 0); $done[$k] = ($done[$k] ?? 0) - $q; } $o[$src] = ($o[$src] ?? 0) + $q;
        }
    }
    foreach (rcLike2('sales_returns', $pid) as $r) if (($r['project_id'] ?? '') === $pid && ($r['status'] ?? '') === 'Active' && ($r['outcome'] ?? '') === 'Credit') foreach ((array)$r['items'] as $x) if (isset($o[$x['src'] ?? ''])) $o[$x['src']] -= (float)$x['qty'];
    return $o;
}
/* In a project whose jobs come from designs, a produced item of the quotation is billed only for the part that was put in a job from the quotation. Ready-made items and charges stay whole. */
function djQuoteLine(string $pid, string $src, array $it): ?array {
    if (!djLines($pid) || ($it['kind'] ?? '') === 'charge' || ($it['make'] ?? '') === 'Readymade') return $it;
    $q = (float)($it['qty'] ?? 0); $b = (float)($it['base'] ?? 0); $in = 0; foreach (rcLike2('jobs', $pid) as $j) if (($j['project_id'] ?? '') === $pid && (($j['status'] ?? '') !== 'Canceled' || !empty($j['short_close']))) foreach ((array)(($j['short_close'] ?? [])['items'] ?? $j['items'] ?? []) as $x) if (($x['src'] ?? '') === $src) $in += (float)$x['qty'];
    $f = min(1, max($q > 0 ? $in / $q : 0, $b > 0 ? (pfBilled(explode(':', $src)[0] . ':')[$src] ?? 0) / $b : 0)); if ($f <= 1e-9) return null;
    $it['qty'] = round($q * $f, 3); $it['base'] = round($b * $f, 2); return $it;
}
/* Rates typed in the draft proforma. Only the rows that were changed are sent; the others stay. */
function djCheckRates(string $id, array &$b, ?array $old): void {
    if (!document('projects', $id)) businessError('Choose a project.'); $in = (array)($b['rates'] ?? []); $out = (array)($old['rates'] ?? []); $seen = [];
    foreach ($in as $src => $r) {
        if (($out[$src] ?? null) == $r) continue; [$did, $k] = djParse((string)$src) ?? ['', '']; $d = $seen[$did] ??= ($did === '' ? [] : document('designs', $did) ?? []); $l = null; foreach ((array)($d['lines'] ?? []) as $x) if ((string)$x['k'] === $k) $l = $x; if (!$l) businessError('A design in this list is not there any more. Open it again.');
        $w = 'Design ' . $k . ' of ' . ($d['no'] ?? '') . ': ';
        if ($r === null) { $n = null; } else {
            foreach (['rate' => 'rate', 'disc' => 'discount', 'gst' => 'GST %'] as $f => $t) { $v = $r[$f] ?? ''; if ($v === '' && $f !== 'rate') $v = 0; if (!is_numeric($v) || !is_finite((float)$v) || (float)$v < 0 || ($f !== 'rate' && (float)$v > 100) || (float)$v > 1e9) businessError($w . 'enter the ' . $t . ' again.'); $r[$f] = (float)$v; }
            if (!($r['rate'] > 0)) businessError($w . 'enter a rate above 0.'); if (!in_array($r['per'] ?? '', ['area', 'piece'], true)) businessError($w . 'choose Per Sq. Ft or Per Piece.');
            $n = ['rate' => round($r['rate'], 4), 'per' => $r['per'], 'disc' => round($r['disc'], 4), 'gst' => (string)$r['gst']];
        }
        $done = pfBilled('D:' . $did . ':')[$src] ?? 0;
        if ($done > 0 && (!$n || djBase($l, $n) < $done - PF_TOL)) businessError($w . number_format($done, 2) . ' before GST is already on proforma invoices, so the amount can\'t go below that.');
        if ($done > 0 && ($o0 = $out[$src] ?? null) && (string)(float)$o0['gst'] !== (string)(float)$n['gst']) businessError($w . 'it is already on a proforma invoice, so the GST % can\'t be changed.');
        if ($n) $out[$src] = $n; else unset($out[$src]);
    }
    $b['rates'] = (object)$out; $b['project_id'] = $id;
}
function djRatesRight(): bool { return partRight(['invoices.']) || (!partUser() && partRight(['projects.', 'quotations.'])); }

/* Tasks Pending Assigning: many tasks of one step are given to one machine or one vendor in one save. */
if ($action === 'jobtasks') {
    $stage = (string)($input['stage'] ?? ''); $tasks = (array)($input['tasks'] ?? []); $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $stage), '-'));
    $may = writeRights(); $full = $may === null || in_array('projects.assign-' . $slug, $may, true); if (!$full && !in_array('design.pending-assign', $may, true)) reject('You do not have permission to assign tasks.', 403);
    txBegin(); if ($stage === '' || $stage === 'Assembly') vfFail('Choose a step.'); if (!$tasks || count($tasks) > 1000) vfFail('Tick between 1 and 1000 tasks.');
    $machine = (string)($input['machine_id'] ?? ''); $vendor = $machine === '' ? (string)($input['vendor_id'] ?? '') : '';
    if ($machine !== '' && ((document('masters/machines/rows', $machine) ?? [])['job_step'] ?? '') !== $stage) vfFail('Choose a machine of this step.');
    if ($machine === '' && ($vendor === '' || !document('masters/vendors/rows', $vendor))) vfFail('Choose a machine or a vendor.');
    $date = vfDate($input['date'] ?? ''); $target = vfDate($input['target'] ?? ''); if ($target < $date) vfFail('The target date can\'t be before the assignment date.');
    $now = gmdate('Y-m-d\TH:i:s.v\Z'); $J = $U = $made = $proj = [];
    foreach ($tasks as $t) {
        $jid = (string)($t['job_id'] ?? ''); $lid = (string)($t['lid'] ?? ''); $j = $J[$jid] ??= document('jobs', $jid, true) ?? [];
        if (!$j || in_array($j['status'] ?? '', ['Canceled', 'Completed'], true)) vfFail('A job in this list is closed. Refresh the page.');
        if (!$full && ($j['designer'] ?? '') !== (string)$user['id']) vfFail('Job ' . ($j['no'] ?? '') . ' is not yours to assign.');
        $u = null; foreach ((array)($j['items'] ?? []) as $it) { if (!empty($it['cancel'])) continue; if (!empty($it['parts'])) { foreach ($it['parts'] as $p) if ($p['lid'] === $lid) $u = $p; } elseif ($it['lid'] === $lid) $u = $it; }
        if (!$u || !in_array($stage, (array)($u['steps'] ?? []), true)) vfFail('A task is not there any more. Refresh the page.');
        if (!isset($U[$jid])) { $U[$jid] = []; foreach (rcLike2('job_assign', $jid) as $a) if (($a['job_id'] ?? '') === $jid) { $k = $a['lid'] . '|' . $a['stage']; $U[$jid][$k] = ($U[$jid][$k] ?? 0) + (!empty($a['closed']) ? (float)$a['completed'] : (float)$a['qty']); } }
        $k = $lid . '|' . $stage; $left = round((float)$u['qty'] - ($U[$jid][$k] ?? 0), 3); $q = round((float)($t['qty'] ?? $left), 3);
        if ($left <= 1e-6 || $q <= 0 || $q > $left + 1e-6) vfFail('A task of Job ' . ($j['no'] ?? '') . ' was just assigned by someone else. Refresh the page.');
        $U[$jid][$k] = ($U[$jid][$k] ?? 0) + $q; $proj[(string)($j['project_id'] ?? '')] = 1;
        $made[bin2hex(random_bytes(12))] = ['job_id' => $jid, 'lid' => $lid, 'stage' => $stage, 'qty' => $q, 'date' => $date, 'assignedAt' => $now, 'target' => $target, 'remarks' => mb_substr(trim((string)($input['remarks'] ?? '')), 0, 2000), 'completed' => 0, 'closed' => false, 'log' => [], 'machine_id' => $machine, 'assignee' => '', 'vendor_id' => $vendor, 'createdAt' => $now, 'updatedAt' => $now, 'rec_by' => $user['id'], 'rec_at' => $now];
    }
    if ($vendor !== '' && count($proj) > 1) vfFail('One Work Order is for one project. Tick the tasks of one project for a vendor.');
    foreach ($made as $aid => $a) vfPut('job_assign', $aid, $a);
    foreach ($J as $jid => $j) if (($j['status'] ?? '') === 'Pending') { $j['status'] = 'In Progress'; $j['updatedAt'] = $now; vfPut('jobs', $jid, $j); }
    txCommit(); foreach ($made as $aid => $a) try { msgOnWrite('job_assign', $aid, null, $a); } catch (Throwable $e) { error_log('Umang messaging queue: ' . get_class($e)); }
    reply(['ok' => true, 'ids' => array_keys($made)]);
}
