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
    foreach ($o as $src => &$it) { $r = djFit($saved[$src] ?? null, $it) ?? djFit($auto($it['item_id']), $it); $it['rated'] = (bool)$r; $it['rate'] = $r['rate'] ?? ''; $it['per'] = $r['per'] ?? ''; $it['disc_pct'] = $r['disc'] ?? ''; $it['gst_pct'] = $r['gst'] ?? '0'; $it['base'] = $r ? djBase($it, $r) : 0.0; }
    unset($it); return $memo[$pid] = $o;
}
/* A design without a size has a rate per piece only; a rate per sq. ft. does not count for it. */
function djFit(?array $r, array $it): ?array { return $r && (($r['per'] ?? '') !== 'area' || ((float)($it['width'] ?? 0) > 0 && (float)($it['height'] ?? 0) > 0)) ? $r : null; }
function djBase(array $it, array $r): float {
    $q = (float)$it['qty']; if (($r['per'] ?? '') === 'area') $q *= (float)$it['width'] * (float)$it['height'] * (DJ_AREA[strtolower(trim((string)$it['uom']))] ?? 0);
    return round($q * (float)$r['rate'] * (1 - min(100, max(0, (float)($r['disc'] ?? 0))) / 100), 2);
}
/* The rate of an item in the approved quotations of the project; a rate per running inch is neither per sq. ft. nor per piece, so it is not taken; null when it is not there or there are two different ones. */
function djAuto(string $pid): callable {
    $name = function (string $id): string { static $m = []; return $m[$id] ??= strtolower(preg_replace('/\s+/', ' ', trim((string)((document('masters/part-names/rows', $id) ?? document('masters/items/rows', $id) ?? [])['name'] ?? '')))); };
    $by = []; foreach (pfQuotations($pid) as $q) if (($q['status'] ?? '') === 'Approved' && ($q['mode'] ?? '') !== 'upload') foreach ((array)($q['items'] ?? []) as $it) {
        if (($it['kind'] ?? '') === 'charge' || perInch($it) || !((float)($it['rate'] ?? 0) > 0) || empty($it['item_id'])) continue;
        $sized = (float)($it['width'] ?? 0) > 0 && (float)($it['height'] ?? 0) > 0 && isset(DJ_AREA[strtolower(trim((string)($it['uom'] ?? '')))]);
        $r = ['rate' => (float)$it['rate'], 'per' => $sized ? 'area' : 'piece', 'disc' => (float)($it['disc_pct'] ?? 0), 'gst' => (string)(float)($it['gst_pct'] ?? 0)]; $by[$name((string)$it['item_id'])][json_encode($r)] = $r;
    }
    return fn(string $item): ?array => ($n = $name($item)) !== '' && count($by[$n] ?? []) === 1 ? reset($by[$n]) : null;
}
/* Quantity of each design row that can be billed: what is on saved delivery challans, less goods returned for credit. Installation does not hold a bill. */
function djReady(string $pid): array {
    $o = []; $jobs = [];
    foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='dispatches' AND body LIKE ?", ['%"' . $pid . '"%'])->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $d = json_decode($r['body'], true); if (($d['project_id'] ?? '') !== $pid) continue;
        foreach ((array)($d['items'] ?? []) as $x) {
            $j = $jobs[$x['job_id']] ??= document('jobs', (string)$x['job_id']) ?? []; $src = ''; foreach ((array)($j['items'] ?? []) as $it) if ($it['lid'] === $x['lid']) $src = (string)($it['src'] ?? ''); if (!djParse($src)) continue;
            $o[$src] = ($o[$src] ?? 0) + (float)$x['qty'];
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
            if (!($r['rate'] > 0)) businessError($w . 'enter a rate above 0.'); if (!in_array($r['per'] ?? '', ['area', 'piece'], true)) businessError($w . 'choose Per Sq. Ft or Per Piece.'); if (!djFit($r, $l)) businessError($w . 'it has no size, so choose Per Piece.');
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
