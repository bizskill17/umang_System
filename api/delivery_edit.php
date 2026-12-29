<?php
/* Edit of a saved delivery challan in Projects > Delivery > Delivery Master (owner, 29/12/2026: until its proforma is made, after that only by an Admin).
   Dispatch No. and project never change. A quantity stays between what passed Quality Check and what is returned, given for installation or billed. The proformas that a challan is on stand in its field "pf", written only here. */
const DC_FIELDS = ['date' => 'Delivery Date', 'delivered_by' => 'Delivered By', 'mode' => 'Delivery Mode', 'mode_type' => '', 'party' => 'Given to', 'party_user' => '', 'party_vendor' => '', 'transporter' => 'Transporter/Courier', 'vehicle' => 'Vehicle', 'installation' => 'Installation Required', 'remarks' => 'Delivery Remarks'];
function dcRows(string $path, string $needle): array { $o = []; foreach (query('SELECT id,body FROM umang_documents WHERE collection_path=? AND body LIKE ?', [$path, '%"' . $needle . '"%'])->fetchAll(PDO::FETCH_ASSOC) as $r) $o[(string)$r['id']] = json_decode($r['body'], true); return $o; }
/* Quantity and installation of each item: ["job|item" => [quantity, install]] */
function dcItems(array $d): array { $o = []; foreach ((array)($d['items'] ?? []) as $x) if (is_array($x)) { $k = ($x['job_id'] ?? '') . '|' . ($x['lid'] ?? ''); $o[$k] = [round(($o[$k][0] ?? 0) + (float)($x['qty'] ?? 0), 3), ($x['install'] ?? true) !== false]; } return $o; }
function dcJobItem(string $k): array { [$jid, $lid] = array_pad(explode('|', $k, 2), 2, ''); $j = document('jobs', $jid) ?? []; $l = array_values((array)($j['items'] ?? [])); foreach ($l as $i => $it) if (($it['lid'] ?? '') === $lid) return [$j, $it, trim(($j['no'] ?? '') . '(' . (preg_match('/^L(\d+)$/D', $lid, $m) ? $m[1] : $i + 1) . ')')]; return [$j, null, (string)($j['no'] ?? '')]; }
/* The proformas of every challan of a project: made after the challan with an item of it, or holding goods that no other challan covers. Advance and canceled ones do not count. */
function dcProformas(string $pid): array {
    $D = array_filter(dcRows('dispatches', $pid), fn($d) => ($d['project_id'] ?? '') === $pid); $o = array_fill_keys(array_keys($D), []); if (!$D) return $o;
    $P = array_filter(dcRows('proformas', $pid), fn($p) => ($p['project_id'] ?? '') === $pid && ($p['type'] ?? '') === 'Bill' && ($p['status'] ?? '') !== 'Canceled'); if (!$P) return $o;
    $at = fn($r) => (string)(($r['rec_at'] ?? '') ?: ($r['createdAt'] ?? '')); $S = $all = $bill = []; $L = djLines($pid);
    foreach ($D as $id => $d) foreach (dcItems($d) as $k => $x) { $s = (string)(dcJobItem($k)[1]['src'] ?? ''); if ($s !== '') { $S[$id][$s] = ($S[$id][$s] ?? 0) + $x[0]; $all[$s] = ($all[$s] ?? 0) + $x[0]; } }
    foreach ($P as $p) foreach ((array)($p['lines'] ?? []) as $l) $bill[(string)($l['src'] ?? '')] = ($bill[(string)($l['src'] ?? '')] ?? 0) + (float)($l['base'] ?? 0);
    foreach ($P as $p) foreach ($D as $id => $d) foreach ((array)($p['lines'] ?? []) as $l) {
        $s = (string)($l['src'] ?? ''); if (!isset($S[$id][$s])) continue; $it = $L[$s] ?? null;
        $over = $it && $it['base'] > 0 && $bill[$s] > $it['base'] * ($all[$s] - $S[$id][$s]) / max(1e-9, $it['qty']) + PF_TOL;
        if ($over || substr($at($p), 0, 19) >= substr($at($d), 0, 19)) { $o[$id][] = (string)($p['no'] ?? ''); break; }
    }
    return array_map(fn($a) => array_values(array_unique($a)), $o);
}
/* Writes the numbers on the challans, for the column Proforma. */
function dcMark(string $pid): void { if ($pid === '') return; foreach (dcProformas($pid) as $id => $nos) { $d = document('dispatches', (string)$id); if ($d && array_values((array)($d['pf'] ?? [])) != $nos) vfPut('dispatches', (string)$id, array_merge($d, ['pf' => $nos])); } }
function dcMarkOnce(): void { $p = []; foreach (query("SELECT body FROM umang_documents WHERE collection_path='proformas'")->fetchAll(PDO::FETCH_COLUMN) as $raw) $p[(string)(json_decode($raw, true)['project_id'] ?? '')] = 1; foreach (array_keys($p) as $x) dcMark((string)$x); }
function dcMay(): bool {
    global $user; if (canManageUsers() || !is_array($user['allowed_views'] ?? null)) return true; $v = 'projects.delivery-master';
    if (!is_array($user['perm_add'] ?? null) && !is_array($user['perm_edit'] ?? null)) return in_array($v, $user['allowed_views'], true);
    return in_array($v, (array)($user['perm_edit'] ?? []), true);
}
/* Called for every saved challan. The receiving copy and the installation certificate are saved as before; only a change of what the challan says is checked. */
function dcGuard(string $id, array &$b, ?array $old): void {
    global $user; if (!$old) { unset($b['pf'], $b['edits']); return; }
    foreach (['no','seq','fy','project_id','customer_id','createdAt','pf','edits'] as $k) if (array_key_exists($k, $old)) $b[$k] = $old[$k]; else unset($b[$k]);
    $txt = fn($v) => is_bool($v) ? ($v ? '1' : '') : trim((string)(is_scalar($v) ? $v : '')); $was = dcItems($old); $now = dcItems($b); $inst = !empty($b['installation']); $say = [];
    if (!$inst) foreach ($now as &$x) $x[1] = true; unset($x); $wasI = empty($old['installation']) ? array_map(fn($x) => [$x[0], true], $was) : $was;
    foreach (array_keys(DC_FIELDS) as $k) if ($txt($b[$k] ?? '') !== $txt($old[$k] ?? '')) $say[$k] = 1; $goods = array_map(fn($x) => $x[0], $now) != array_map(fn($x) => $x[0], $was); $ticks = $now != $wasI && !$goods;
    if (!$say && $now == $wasI) return;
    if (!dcMay()) businessError('You may not change a delivery. Ask the administrator for the right to edit in Delivery Master.');
    $adm = canManageUsers(); $pid = (string)($old['project_id'] ?? ''); $p = document('projects', $pid, true) ?? []; $pf = dcProformas($pid)[$id] ?? [];
    if ($pf && !$adm) businessError('Proforma ' . implode(', ', $pf) . ' is made for this delivery. Only an Admin can change it now.');
    if (($p['status'] ?? '') !== 'In Progress' || !empty($p['order_canceled'])) { if (!$adm) businessError('This project is ' . (!empty($p['order_canceled']) ? 'canceled' : strtolower((string)($p['status'] ?? 'closed'))) . '. Only an Admin can change its delivery.'); if ($goods || $ticks || isset($say['installation'])) businessError('This project is closed, so the items and quantities of its delivery can\'t be changed.'); }
    if (isset($say['date']) && !preg_match('/^\d{4}-\d\d-\d\d$/D', (string)($b['date'] ?? ''))) businessError('Enter the Delivery Date.'); if (isset($say['delivered_by']) && $txt($b['delivered_by'] ?? '') === '') businessError('Choose who delivered.'); if ($txt($b['mode_type'] ?? '') === '' && isset($say['mode_type'])) businessError('Choose the Delivery Mode.');
    if ((isset($say['party']) || isset($say['mode_type'])) && ($b['mode_type'] ?? '') === 'Outsource' && !document('masters/vendors/rows', (string)($b['party'] ?? '') ?: '-')) businessError('Choose the vendor.');
    if (isset($say['mode_type']) || isset($say['party'])) foreach (dcRows('work_orders', $id) as $w) if (!in_array($w['status'] ?? '', ['Cancelled', 'Canceled'], true)) foreach ((array)($w['lines'] ?? []) as $l) if (($l['kind'] ?? '') === 'dispatches' && ($l['source_id'] ?? '') === $id) businessError('Work Order ' . ($w['no'] ?? '') . ' is made for this delivery, so its vendor can\'t be changed. Cancel the Work Order first.');
    $ret = $ins = []; foreach (dcRows('sales_returns', $id) as $r) if (($r['dispatch_id'] ?? '') === $id && ($r['status'] ?? '') === 'Active') { if (($r['date'] ?? '') !== '' && isset($say['date']) && $r['date'] < $b['date']) businessError('Goods of this delivery came back on ' . date('d/m/Y', strtotime($r['date'])) . ', so the Delivery Date can\'t be later.'); foreach (dcItems($r) as $k => $x) $ret[$k] = ($ret[$k] ?? 0) + $x[0]; }
    foreach (dcRows('installations', $id) as $r) if (($r['dispatch_id'] ?? '') === $id) { $k = ($r['job_id'] ?? '') . '|' . ($r['lid'] ?? ''); $ins[$k] = round(($ins[$k] ?? 0) + (!empty($r['closed']) ? (float)($r['done'] ?? 0) : (float)($r['qty'] ?? 0)), 3); }
    $f = fn($n) => rtrim(rtrim(number_format((float)$n, 3, '.', ''), '0'), '.'); $what = []; $less = [];
    if ($goods && (count((array)($b['items'] ?? [])) !== count($now) || !$now)) businessError('Enter the quantity of at least one item.');
    foreach ($now + $was as $k => $_) {
        $k = (string)$k; $q = $now[$k][0] ?? 0; $q0 = $was[$k][0] ?? 0; [$j, $it, $name] = dcJobItem($k); $label = 'Job ' . $name . ($it ? ' ' . mName('items', (string)($it['item_id'] ?? '')) : '');
        if (isset($now[$k]) && !($q > 0 && is_finite($q))) businessError($label . ': enter a quantity above 0, or take the item off.');
        if ($q > $q0 + 1e-6) {
            if (!$it || ($j['project_id'] ?? '') !== $pid || ($j['status'] ?? '') === 'Canceled') businessError('An item is not in a job of this project.');
            $ok = 0; [$jid, $lid] = explode('|', $k, 2); foreach (dcRows('qc', $jid) as $c) if (($c['job_id'] ?? '') === $jid && ($c['lid'] ?? '') === $lid) $ok += (float)($c['passed'] ?? 0);
            $out = 0; foreach (dcRows('dispatches', $jid) as $o => $d) if ((string)$o !== $id) $out += dcItems($d)[$k][0] ?? 0; $max = max($q0, round(min($ok, (float)($it['qty'] ?? 0)) - $out, 3));
            if ($q > $max + 1e-6) businessError($label . ': only ' . $f($max) . ' can be on this delivery. That is what passed Quality Check and is not on another delivery.');
        }
        if ($q < $q0 - 1e-6 && $q < ($ret[$k] ?? 0) - 1e-6) businessError($label . ': ' . $f($ret[$k]) . ' came back from the client, so the quantity can\'t be less.');
        if (($ins[$k] ?? 0) > 0 && (!$inst || !($now[$k][1] ?? true) || $q < $q0 - 1e-6 && $q < $ins[$k] - 1e-6)) businessError($label . ': ' . $f($ins[$k]) . ' is given for installation, so ' . ($inst && ($now[$k][1] ?? true) ? 'the quantity can\'t be less.' : 'Installation Required stays.'));
        if (abs($q - $q0) > 1e-6) $what[] = $label . ': ' . ($q0 > 0 ? $f($q0) : 'not on the delivery') . ' → ' . ($q > 0 ? $f($q) : 'taken off');
        elseif ($inst && ($now[$k][1] ?? true) !== ($wasI[$k][1] ?? true)) $what[] = $label . ': installation ' . ($now[$k][1] ? 'needed' : 'not needed');
        if ($q < $q0 - 1e-6 && $it && ($s = (string)($it['src'] ?? '')) !== '') $less[$s] = [($less[$s][0] ?? 0) + $q0 - $q, $label];
    }
    if ($less) { // what is billed stays covered by goods on challans, by the same rule as a new proforma
        $L = djLines($pid); $go = djReady($pid); $bl = pfBilled('"' . $pid . '"'); $ah = djAhead($pid); $back = pfCredited($pid, 'return');
        foreach ($less as $s => [$n, $label]) {
            $on = ($bl[$s] ?? 0) + ($ah[$s] ?? 0); if ($on <= PF_TOL) continue; $it = $L[$s] ?? null; $nos = $pf ? ' in proforma ' . implode(', ', $pf) : '';
            $bad = !djOwn((string)$s) || !$it || !($it['base'] > 0) || $on > $it['base'] * min(1, max(0, ($go[$s] ?? 0) - $n) / max(1e-9, $it['qty'])) + ($back[$s] ?? 0) + PF_TOL;
            if ($bad) businessError($label . ' is billed' . $nos . ', so its quantity can\'t be that low. Change or cancel the proforma first.');
        }
    }
    $nm = function (string $k, array $d) use ($txt): string { $v = $txt($d[$k] ?? ''); if ($k === 'date') return msgDmy($v); if ($k === 'installation') return $v ? 'Yes' : 'No'; if ($k === 'delivered_by') return mName('users', $v); if ($k === 'mode') return mName('delivery-modes', $v) ?: $txt($d['mode_type'] ?? ''); if ($k === 'party') return mName(($d['mode_type'] ?? '') === 'Outsource' ? 'vendors' : 'users', $v); if ($k === 'transporter') return mName('transporters', $v); if ($k === 'vehicle') return mName('vehicles', $v); return $v; };
    $head = []; foreach (DC_FIELDS as $k => $t) if ($t !== '' && (isset($say[$k]) || $k === 'mode' && isset($say['mode_type'])) && ($x = $nm($k, $old)) !== ($y = $nm($k, $b))) $head[] = $t . ': ' . ($x === '' ? '—' : $x) . ' → ' . ($y === '' ? '—' : $y);
    if ($t = array_merge($head, $what)) $b['edits'] = array_slice(array_merge((array)($old['edits'] ?? []), [['at' => gmdate('Y-m-d\TH:i:s\Z'), 'by' => (string)($user['id'] ?? ''), 'what' => $t]]), -100);
}
/* After an edit: an item that needs installation only now goes to its Installation Person & PPT by itself, as on a new challan. More of an item that is given already waits in Assign Installation. */
function dcAfter(string $id, array $b, array $old): void {
    if (empty($b['installation'])) return; $was = empty($old['installation']) ? [] : dcItems($old); $has = []; foreach (dcRows('installations', $id) as $r) $has[($r['job_id'] ?? '') . '|' . ($r['lid'] ?? '')] = 1;
    $new = array_values(array_filter((array)$b['items'], function ($x) use ($was, $has) { $k = $x['job_id'] . '|' . $x['lid']; return !isset($has[$k]) && !($was[$k][1] ?? false); })); if ($new) instAuto($id, ['items' => $new] + $b);
}
