<?php
/* Goods returned, credit notes and order cancellation.
   sales_returns   goods that came back on a challan: made again free of cost (Rework) or not to be paid for (Credit)
   bill_waivers    part of an item or charge that will never be billed, because it was returned or the order was canceled
   credit_notes    reduce a tax invoice; they count only after posting in Tally, then the value is adjusted on the invoice
                   and anything more becomes the client's advance (kept as a receipt of type Credit). */
if (!defined('UMANG_VENDOR_FINANCE')) exit;
if ($action !== 'credit') return;
$cmd = (string)($input['cmd'] ?? ''); $now = gmdate('Y-m-d\TH:i:s\Z'); $by = (string)($input['by'] ?? ''); $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
$allowed = writeRights(); $note = ['invoices.credit-notes', 'invoices.invoice-master', 'invoices.add', 'invoices.pending-tally'];
$need = ['return' => null, 'return_cancel' => null, 'note_save' => $note, 'note_cancel' => $note, 'post' => $note, 'unlock' => $note, 'cancel_order' => null];
if (!array_key_exists($cmd, $need)) reject('Unknown action.');
if (empty($user['owner']) && is_array($allowed)) { $ok = $need[$cmd] === null ? (bool)array_filter($allowed, fn($v) => str_starts_with((string)$v, 'projects.')) : seesAndWrites($need[$cmd], ['invoices']); if (!$ok) reject('You do not have permission for this.', 403); }
$date = vfDate($input['date'] ?? $today); if ($date > $today) reject('The date can\'t be in the future.');
$reason = trim((string)($input['reason'] ?? '')); if (mb_strlen($reason) > 1000) reject('The reason is too long.');
$like = function (string $path, string $id): array { return $id === '' ? [] : rcLike($path, $id); };
$notes = fn(string $inv): array => array_filter($like('credit_notes', $inv), fn($c) => ($c['invoice_id'] ?? '') === $inv && ($c['status'] ?? '') !== 'Canceled');
/* Amount before GST of each item or charge on one tax invoice, less what is already credited. */
$onInvoice = function (array $i, string $except = '') use ($notes): array {
    $o = []; foreach ((array)($i['proforma_ids'] ?? []) as $pid) { $p = document('proformas', (string)$pid); foreach ((array)($p['lines'] ?? []) as $l) { $s = (string)$l['src']; $o[$s] ??= ['base' => 0, 'l' => $l]; $o[$s]['base'] += (float)$l['base']; } }
    foreach ($notes($i['id']) as $c) if ($c['id'] !== $except) foreach ((array)$c['lines'] as $l) if (isset($o[$l['src'] ?? ''])) $o[$l['src']]['base'] -= (float)$l['base']; return $o;
};
$projInvoices = fn(string $pid): array => array_filter($like('invoices', $pid), fn($i) => ($i['project_id'] ?? '') === $pid && ($i['status'] ?? '') === 'Active');
/* Makes credit notes for the given amounts, latest invoice first, one note for each invoice. */
$makeNotes = function (string $pid, array $want, string $kind, string $ref, string $why) use ($projInvoices, $onInvoice, $date, $by, $now, $user): array {
    $inv = $projInvoices($pid); uasort($inv, fn($a, $b) => strcmp((string)$b['date'], (string)$a['date'])); $made = [];
    foreach ($inv as $i) {
        $lines = []; $has = $onInvoice($i);
        foreach ($want as $src => $amt) { if ($amt <= PF_TOL || empty($has[$src]) || $has[$src]['base'] <= 0) continue; $take = round(min($amt, $has[$src]['base']), 2); $l = $has[$src]['l']; $lines[] = ['src' => $src, 'item_id' => $l['item_id'] ?? '', 'description' => $l['description'] ?? '', 'base' => $take, 'gst_pct' => $l['gst_pct'] ?? '', 'gst' => round($take * (float)($l['gst_pct'] ?? 0) / 100, 2)]; $want[$src] = $amt - $take; }
        if (!$lines) continue; [$no, $seq] = vfNumber('CN', (string)$i['firm_id'], $date); $id = bin2hex(random_bytes(16)); $sub = array_sum(array_column($lines, 'base')); $gst = array_sum(array_column($lines, 'gst'));
        vfPut('credit_notes', $id, ['no' => $no, 'seq' => $seq, 'date' => $date, 'invoice_id' => $i['id'], 'invoice_no' => $i['no'], 'project_id' => $pid, 'customer_id' => $i['customer_id'], 'firm_id' => $i['firm_id'], 'kind' => $kind, 'ref_id' => $ref, 'lines' => $lines, 'subtotal' => round($sub, 2), 'gst' => round($gst, 2), 'total' => round($sub + $gst, 2), 'reason' => $why, 'status' => 'Pending Tally', 'tally' => null, 'by' => $by, 'createdAt' => $now, 'updatedAt' => $now, 'rec_by' => $user['id'], 'rec_at' => $now]); $made[] = $no;
    }
    foreach ($want as $amt) if ($amt > PF_TOL) vfFail('Part of this is on a proforma that is not posted in Tally yet. Edit or cancel that proforma first.');
    return $made;
};
$waive = function (string $pid, string $src, float $base, string $kind, string $ref, string $why) use ($by, $now): void { if ($base <= 0.005) return; vfPut('bill_waivers', bin2hex(random_bytes(16)), ['project_id' => $pid, 'src' => $src, 'base' => round($base, 2), 'kind' => $kind, 'ref_id' => $ref, 'reason' => $why, 'status' => 'Active', 'by' => $by, 'createdAt' => $now, 'updatedAt' => $now]); };
/* Delivered quantity by item (the src of the job item), less goods returned for credit. */
$delivered = function (string $pid) use ($like): array {
    $o = []; $jobs = []; foreach ($like('dispatches', $pid) as $d) if (($d['project_id'] ?? '') === $pid) foreach ((array)$d['items'] as $x) { $j = $jobs[$x['job_id']] ??= document('jobs', (string)$x['job_id']) ?? []; foreach ((array)($j['items'] ?? []) as $it) if ($it['lid'] === $x['lid'] && !empty($it['src'])) $o[$it['src']] = ($o[$it['src']] ?? 0) + (float)$x['qty']; }
    foreach ($like('sales_returns', $pid) as $r) if (($r['project_id'] ?? '') === $pid && $r['status'] === 'Active' && $r['outcome'] === 'Credit') foreach ($r['items'] as $x) if (!empty($x['src'])) $o[$x['src']] = ($o[$x['src']] ?? 0) - (float)$x['qty']; return $o;
};
$projLines = function (string $pid): array { $o = []; $foc = isFoc(document('projects', $pid)); foreach (pfQuotations($pid) as $qid => $q) { if (($q['status'] ?? '') === 'Canceled' || ($q['mode'] ?? '') === 'upload') continue; if (($q['status'] ?? '') !== 'Approved' && !$foc) vfFail('Quotation ' . ($q['no'] ?? '') . ' is not approved now. Approve or cancel it first.'); foreach (pfLines($q) as $lk => $it) if ($it = djQuoteLine($pid, $qid . ':' . $lk, $it)) $o[$qid . ':' . $lk] = $it; } $o += djLines($pid);
    if ($foc) { $o = array_filter($o, fn($it) => ($it['kind'] ?? '') !== 'charge'); foreach ($o as &$it) { $it['base'] = 0.0; $it['rated'] = true; } unset($it); } return $o; }; // free of cost: only the quantities count, nothing has a value
$billedOf = fn(string $pid, bool $posted): array => pfBilled('"' . $pid . '"', '', $posted);
/* An item of a job whose rate nobody has filled yet has no value, so what the client pays or gets back for it can't be worked out. */
$norate = fn(array $it): bool => isset($it['rated']) && !$it['rated'];

txBegin();
query('INSERT IGNORE INTO umang_leases(lease_key,holder,expires_at) VALUES(?,?,0)', ['client-receipts', '']); query('SELECT holder FROM umang_leases WHERE lease_key=? FOR UPDATE', ['client-receipts'])->fetchColumn();
query('INSERT IGNORE INTO umang_leases(lease_key,holder,expires_at) VALUES(?,?,0)', ['tally-posting', '']); query('SELECT holder FROM umang_leases WHERE lease_key=? FOR UPDATE', ['tally-posting'])->fetchColumn();

if ($cmd === 'return') {
    $did = (string)($input['dispatch_id'] ?? ''); $d = document('dispatches', $did, true); if (!$d) vfFail('Choose the challan.'); if ($date < ($d['date'] ?? '')) vfFail('The return date can\'t be before the delivery date.'); if ($reason === '') vfFail('Enter why the goods came back.');
    $out = (string)($input['outcome'] ?? ''); if (!in_array($out, ['Rework', 'Credit'], true)) vfFail('Choose what to do with the returned goods.'); $pid = (string)$d['project_id']; $p = document('projects', $pid) ?? [];
    $max = []; foreach ((array)$d['items'] as $x) $max[$x['job_id'] . '|' . $x['lid']] = ($max[$x['job_id'] . '|' . $x['lid']] ?? 0) + (float)$x['qty'];
    foreach ($like('sales_returns', $did) as $r) if ($r['dispatch_id'] === $did && $r['status'] === 'Active') foreach ($r['items'] as $x) $max[$x['job_id'] . '|' . $x['lid']] -= (float)$x['qty'];
    $items = []; foreach ((array)($input['items'] ?? []) as $x) { $q = round((float)($x['qty'] ?? 0), 3); if ($q <= 0) continue; $k = $x['job_id'] . '|' . $x['lid']; if (!isset($max[$k]) || $q > $max[$k] + 1e-6) vfFail('A returned quantity is more than what was delivered on this challan.'); $max[$k] -= $q; $src = ''; foreach ((array)((document('jobs', (string)$x['job_id']) ?? [])['items'] ?? []) as $it) if ($it['lid'] === $x['lid']) $src = (string)($it['src'] ?? ''); $items[] = ['job_id' => (string)$x['job_id'], 'lid' => (string)$x['lid'], 'qty' => $q, 'src' => $src]; }
    if (!$items) vfFail('Enter the returned quantity of at least one item.'); $id = bin2hex(random_bytes(16)); [$no, $seq] = vfNumber('SR', (string)($p['firm_id'] ?? ''), $date); $made = []; $hand = false;
    if ($out === 'Credit') {
        $sum = []; foreach ($items as $x) { if ($x['src'] === '') $hand = !isFoc($p); else $sum[$x['src']] = ($sum[$x['src']] ?? 0) + $x['qty']; }
        if ($sum && !isFoc($p)) { $L = $projLines($pid); $all = $billedOf($pid, false); $wv = pfWaived($pid); $cr = pfCredited($pid); $ah = djAhead($pid); $del = $delivered($pid); $want = [];
            foreach ($sum as $src => $q) { $it = $L[$src] ?? null; if ($it && $norate($it)) vfFail((mName('items', $it['item_id'] ?? '') ?: 'An item') . ' has no rate yet. Fill it in Draft Proforma first, so that the credit can be worked out.'); if (!$it || !((float)$it['qty'] > 0)) { $hand = true; continue; } $tot = (float)$it['base']; $this1 = $tot * $q / (float)$it['qty']; $open = max(0, $tot * min(1, ($del[$src] ?? 0) / (float)$it['qty']) - (($all[$src] ?? 0) - ($cr[$src] ?? 0))); $w = min($this1, $open, max(0, $tot - ($all[$src] ?? 0) - ($wv[$src] ?? 0))); if (($ah[$src] ?? 0) > PF_TOL && $w > max(0, $open - $ah[$src]) + PF_TOL) $hand = true; /* billed earlier from the quotation, so the credit is given on that line of the invoice */ $waive($pid, $src, $w, 'return', $id, 'Returned ' . $no); $want[$src] = round($this1 - $w, 2); }
            $made = $makeNotes($pid, $want, 'return', $id, 'Goods returned ' . $no . ': ' . $reason); }
    }
    vfPut('sales_returns', $id, ['no' => $no, 'seq' => $seq, 'date' => $date, 'dispatch_id' => $did, 'project_id' => $pid, 'customer_id' => $d['customer_id'] ?? ($p['customer_id'] ?? ''), 'outcome' => $out, 'items' => $items, 'reason' => $reason, 'photo' => vfAttachment($input['photo'] ?? null), 'by' => $by, 'status' => 'Active', 'credit_nos' => $made, 'by_hand' => $hand, 'createdAt' => $now, 'updatedAt' => $now, 'rec_by' => $user['id'], 'rec_at' => $now]);
    txCommit(); reply(['ok' => true, 'id' => $id, 'no' => $no, 'notes' => $made, 'by_hand' => $hand]);
}
if ($cmd === 'return_cancel') {
    $id = (string)($input['id'] ?? ''); $r = document('sales_returns', $id, true); if (!$r || $r['status'] !== 'Active') vfFail('This return is already canceled.'); if ($reason === '') vfFail('Enter the reason.');
    foreach ($like('jobs', $id) as $j) if (($j['rework']['return_id'] ?? '') === $id && $j['status'] !== 'Canceled') vfFail('A free rework job is made for it. Cancel that job first.');
    foreach ($like('credit_notes', $id) as $c) if (($c['ref_id'] ?? '') === $id && $c['status'] !== 'Canceled') { if ($c['status'] === 'Posted') vfFail('Credit note ' . $c['no'] . ' is posted in Tally. An admin must unlock it first.'); $c['status'] = 'Canceled'; $c['cancel'] = ['by' => $by, 'at' => $now, 'reason' => $reason]; vfPut('credit_notes', $c['id'], $c); }
    foreach ($like('bill_waivers', $id) as $w) if (($w['ref_id'] ?? '') === $id) { $w['status'] = 'Canceled'; vfPut('bill_waivers', $w['id'], $w); }
    $r['status'] = 'Canceled'; $r['cancel'] = ['by' => $by, 'at' => $now, 'reason' => $reason]; $r['updatedAt'] = $now; vfPut('sales_returns', $id, $r); txCommit(); reply(['ok' => true]);
}
if ($cmd === 'note_save') {
    $id = (string)($input['id'] ?? ''); $old = $id !== '' ? document('credit_notes', $id, true) : null; if ($id !== '' && (!$old || $old['status'] !== 'Pending Tally')) vfFail('This credit note can\'t be edited.');
    $iid = $old ? $old['invoice_id'] : (string)($input['invoice_id'] ?? ''); $i = document('invoices', $iid, true); if (!$i || ($i['status'] ?? '') !== 'Active') vfFail('Choose the tax invoice.'); $i['id'] = $iid; if ($date < $i['date']) vfFail('The credit note can\'t be dated before the invoice.'); if ($reason === '') vfFail('Enter the reason.');
    $has = $onInvoice($i, $id); $lines = []; $sub = 0; $gst = 0;
    foreach ((array)($input['lines'] ?? []) as $l) { $b = vfMoney($l['base'] ?? 0) / 100; if ($b <= 0) continue; $src = (string)($l['src'] ?? '');
        if ($src !== '') { if (empty($has[$src]) || $b > $has[$src]['base'] + 0.01) vfFail('An amount is more than what is left on the invoice for that item.'); $x = $has[$src]['l']; $row = ['src' => $src, 'item_id' => $x['item_id'] ?? '', 'description' => $x['description'] ?? '', 'gst_pct' => $x['gst_pct'] ?? '']; }
        else { $pc = (string)($l['gst_pct'] ?? '0'); if (!is_numeric($pc) || $pc < 0 || $pc > 100) vfFail('Enter GST % from 0 to 100.'); $row = ['src' => '', 'item_id' => '', 'description' => mb_substr(trim((string)($l['description'] ?? '')), 0, 200) ?: 'Adjustment', 'gst_pct' => $pc]; }
        $row['base'] = $b; $row['gst'] = round($b * (float)$row['gst_pct'] / 100, 2); $lines[] = $row; $sub += $b; $gst += $row['gst']; }
    if (!$lines) vfFail('Enter an amount for at least one item.'); $total = round($sub + $gst, 2); $other = 0; foreach ($notes($iid) as $c) if ($c['id'] !== $id) $other += (float)$c['total']; if ($total + $other > (float)$i['after'] + 1) vfFail('Credit notes can\'t be more than the invoice amount ' . number_format((float)$i['after'], 2) . '.');
    $b = ['date' => $date, 'lines' => $lines, 'subtotal' => round($sub, 2), 'gst' => round($gst, 2), 'total' => $total, 'reason' => $reason, 'by' => $by, 'updatedAt' => $now];
    if ($old) $b = array_merge($old, $b); else { $id = bin2hex(random_bytes(16)); [$no, $seq] = vfNumber('CN', rcFirm($i), $date); $b += ['no' => $no, 'seq' => $seq, 'invoice_id' => $iid, 'invoice_no' => $i['no'], 'project_id' => $i['project_id'] ?? '', 'customer_id' => $i['customer_id'], 'firm_id' => rcFirm($i), 'kind' => 'manual', 'ref_id' => '', 'status' => 'Pending Tally', 'tally' => null, 'createdAt' => $now, 'rec_by' => $user['id'], 'rec_at' => $now]; }
    vfPut('credit_notes', $id, $b); txCommit(); reply(['ok' => true, 'id' => $id, 'no' => $b['no']]);
}
if (in_array($cmd, ['note_cancel', 'post', 'unlock'], true)) {
    $id = (string)($input['id'] ?? ''); $c = document('credit_notes', $id, true); if (!$c) vfFail('Credit note not found.');
    if ($cmd === 'note_cancel') { if ($c['status'] !== 'Pending Tally') vfFail('Only a credit note waiting for Tally can be canceled.'); if ($c['kind'] === 'return') vfFail('Cancel the goods return ' . 'instead; this credit note is canceled with it.'); if ($c['kind'] === 'cancel') vfFail('This credit note belongs to a canceled order and is needed.'); if ($reason === '') vfFail('Enter the reason.'); $c['status'] = 'Canceled'; $c['cancel'] = ['by' => $by, 'at' => $now, 'reason' => $reason]; }
    elseif ($cmd === 'post') {
        if ($c['status'] !== 'Pending Tally') vfFail('This credit note is not waiting for Tally. Refresh the page.'); $no = trim((string)($input['no'] ?? '')); if ($no === '' || mb_strlen($no) > 60) vfFail('Enter the Tally Credit Note No.'); if ($date < $c['date']) vfFail('The Tally date can\'t be before the credit note date.');
        foreach ($like('credit_notes', (string)$c['firm_id']) as $x) if ($x['id'] !== $id && !empty($x['tally']) && strcasecmp($x['tally']['no'], $no) === 0) vfFail('Tally No. ' . $no . ' is already used for ' . $x['no'] . '.');
        $i = document('invoices', $c['invoice_id'], true); if (!$i || $i['status'] !== 'Active') vfFail('The invoice of this credit note is canceled.'); $rid = bin2hex(random_bytes(16)); $tot = rcCents($c['total']); [$m, $t] = rcSettled($c['invoice_id']); $use = min($tot, max(0, rcCents($i['after']) - $m - $t)); $base = ['customer_id' => $c['customer_id'], 'firm_id' => $c['firm_id'], 'date' => $date, 'by' => $by, 'createdAt' => $now, 'updatedAt' => $now, 'rec_by' => $user['id'], 'rec_at' => $now];
        vfPut('receipts', $rid, $base + ['type' => 'Credit', 'status' => 'Active', 'no' => $c['no'], 'amount' => $tot / 100, 'mode' => 'Credit Note', 'ref' => $no, 'remarks' => $c['reason'], 'credit_note_id' => $id]);
        if ($use) vfPut('receipt_allocations', bin2hex(random_bytes(16)), $base + ['receipt_id' => $rid, 'invoice_id' => $c['invoice_id'], 'amount' => $use / 100, 'tds' => 0, 'kind' => 'credit', 'via' => 'credit', 'status' => 'Active', 'cert' => null, 'remarks' => '']); rcRefresh($c['invoice_id']);
        $c['status'] = 'Posted'; $c['receipt_id'] = $rid; $c['tally'] = ['no' => $no, 'date' => $date, 'pdf' => vfAttachment($input['pdf'] ?? null), 'by' => $by, 'at' => $now]; $adv = ($tot - $use) / 100;
    } else {
        if (!canManageUsers()) vfFail('Only an admin can unlock a posted credit note.'); if ($c['status'] !== 'Posted') vfFail('This credit note is not posted.'); if ($reason === '') vfFail('Enter the reason.'); $rid = (string)$c['receipt_id'];
        $as = rcAllocs('receipt_id', $rid); foreach ($as as $a) if (($a['via'] ?? '') !== 'credit') vfFail('Its value was already adjusted or refunded. Undo that first.'); foreach ($as as $a) { $a['status'] = 'Undone'; $a['undo'] = ['by' => $by, 'at' => $now, 'reason' => $reason]; vfPut('receipt_allocations', $a['id'], $a); }
        $r = document('receipts', $rid, true); if ($r) { $r['status'] = 'Canceled'; vfPut('receipts', $rid, $r); } rcRefresh($c['invoice_id']); $c['tally_log'] = array_merge((array)($c['tally_log'] ?? []), [$c['tally'] + ['unlocked_at' => $now, 'reason' => $reason]]); $c['tally'] = null; $c['receipt_id'] = ''; $c['status'] = 'Pending Tally';
    }
    $c['updatedAt'] = $now; vfPut('credit_notes', $id, $c); txCommit(); reply(['ok' => true, 'advance' => $adv ?? 0]);
}
// cancel_order: what the client still takes and pays for is fixed; the rest is stopped, never billed, or credited.
if (!canManageUsers()) vfFail('Only an admin can cancel an order.'); $pid = (string)($input['project_id'] ?? ''); $p = document('projects', $pid, true); if (!$p || ($p['status'] ?? '') !== 'In Progress') vfFail('Choose a project in progress.'); if (!empty($p['order_canceled'])) vfFail('This order is already canceled.'); if ($reason === '') vfFail('Enter the reason.');
$L = $projLines($pid); $all = $billedOf($pid, false); $posted = $billedOf($pid, true); $wv = pfWaived($pid); $cr = pfCredited($pid); $want = []; $keep = []; $sent = []; $off = [];
foreach ($like('dispatches', $pid) as $d) if (($d['project_id'] ?? '') === $pid) foreach ((array)$d['items'] as $x) $sent[$x['job_id'] . '|' . $x['lid']] = ($sent[$x['job_id'] . '|' . $x['lid']] ?? 0) + (float)$x['qty'];
foreach ($L as $src => $it) {
    $in = (array)($input['lines'][$src] ?? null); if (!isset($in['charge'])) vfFail('Open the page again; an item or charge has changed.');
    if ($norate($it) && (float)($in['qty'] ?? 0) > 0) vfFail((mName('items', $it['item_id'] ?? '') ?: 'An item') . ' has no rate yet. Fill it in Draft Proforma first, so that what the client takes can be billed.'); $tot = (float)$it['base']; $ch = vfMoney($in['charge']) / 100; $bl = $all[$src] ?? 0; $c0 = $cr[$src] ?? 0; $w0 = $wv[$src] ?? 0; $net = $bl - $c0;
    if ($ch > $tot - $w0 - $c0 + PF_TOL) vfFail('The client can\'t pay more for an item than its full amount. Use Add Charge for a cancellation charge.');
    if ($ch < $net - PF_TOL) { if ($bl - ($posted[$src] ?? 0) > PF_TOL) vfFail('An item to be reduced is on a proforma that is not posted in Tally. Edit or cancel that proforma first.'); $want[$src] = round($net - $ch, 2); $waive($pid, $src, $tot - $bl - $w0, 'cancel', $pid, 'Order canceled'); }
    else $waive($pid, $src, $tot - $bl - $w0 - max(0, $ch - $net), 'cancel', $pid, 'Order canceled');
    if (($it['kind'] ?? '') !== 'charge') $keep[$src] = max(0, round((float)($in['qty'] ?? 0), 3)); if ($norate($it)) $off[$src] = 1; // not taken and never priced: it is not in the bill at all
}
$jobs = array_filter($like('jobs', $pid), fn($j) => ($j['project_id'] ?? '') === $pid && ($j['status'] ?? '') !== 'Canceled'); uasort($jobs, fn($a, $b) => ($a['seq'] ?? 0) <=> ($b['seq'] ?? 0)); $extra = $keep;
foreach ($jobs as $j) foreach ($j['items'] as $it) if (!empty($it['src'])) $extra[$it['src']] = ($extra[$it['src']] ?? 0) - ($sent[$j['id'] . '|' . $it['lid']] ?? 0);
foreach ($extra as $src => $x) if ($x < -1e-6) vfFail('The quantity the client takes can\'t be less than what is already delivered.');
$open = 0; foreach ($jobs as $j) {
    $items = []; $was = $j['items']; $done = true;
    foreach ($was as $it) {
        $s = $sent[$j['id'] . '|' . $it['lid']] ?? 0; $src = (string)($it['src'] ?? ''); $q = $s; if ($src !== '') { $t = min(max(0, (float)$it['qty'] - $s), $extra[$src] ?? 0); $q += $t; $extra[$src] = ($extra[$src] ?? 0) - $t; } $q = round($q, 3);
        $lids = array_merge([$it['lid']], array_column((array)($it['parts'] ?? []), 'lid')); $ok = 0; foreach ($like('qc', $j['id']) as $k) if (($k['job_id'] ?? '') === $j['id'] && $k['lid'] === $it['lid']) $ok += (float)$k['passed'];
        if ($q < (float)$it['qty'] && $ok >= $q - 1e-6) foreach ($like('job_assign', $j['id']) as $a) if ($a['job_id'] === $j['id'] && in_array($a['lid'], $lids, true) && empty($a['closed'])) { $a['qty'] = (float)$a['completed']; $a['closed'] = true; $a['remarks'] = trim(($a['remarks'] ?? '') . "\nOrder canceled"); vfPut('job_assign', $a['id'], $a); }
        if ($q <= 1e-6) continue; if ($ok < $q - 1e-6) $done = false; if ($q > $s + 1e-6) $open++; $it['qty'] = $q; foreach ((array)($it['parts'] ?? []) as $n => $pt) $it['parts'][$n]['qty'] = round((float)$pt['per'] * $q, 3); $items[] = $it;
    }
    $j['short_close'] = ['at' => $now, 'by' => $by, 'items' => array_values(array_filter($was, fn($x) => !isset($off[$x['src'] ?? ''])))]; if ($items) { $j['items'] = $items; $j['status'] = $done ? 'Completed' : 'In Progress'; } else { $j['status'] = 'Canceled'; $j['cancel'] = ['by' => $by, 'date' => $date, 'reason' => 'Order canceled: ' . $reason]; } $j['updatedAt'] = $now; vfPut('jobs', $j['id'], $j);
}
foreach ($extra as $src => $x) if ($x > 1e-6) vfFail('The quantity the client takes is more than what is in jobs.');
$made = $makeNotes($pid, $want, 'cancel', $pid, 'Order canceled: ' . $reason); $left = 0; $w2 = pfWaived($pid); $post2 = $billedOf($pid, true); $ah = djAhead($pid); foreach ($L as $src => $it) $left += max(0, (float)$it['base'] - ($post2[$src] ?? 0) - ($w2[$src] ?? 0) - ($ah[$src] ?? 0) - PF_TOL);
$p['order_canceled'] = ['date' => $date, 'by' => $by, 'reason' => $reason, 'at' => $now, 'by_job' => 1]; /* by_job: worked out after jobs and quotations were separated, see djOldJobs */ $final = !$open && $left <= 0 && !$made; if ($final) { $p['status'] = 'Canceled'; $p['cancel'] = ['by' => $by, 'date' => $date, 'reason' => $reason]; } $p['updatedAt'] = $now; vfPut('projects', $pid, $p);
txCommit(); if ($final) { try { msgOnWrite('projects', $pid, ['status' => 'In Progress'] + $p, $p); } catch (Throwable $e) { error_log('Umang messaging queue: ' . get_class($e)); } }
reply(['ok' => true, 'final' => $final, 'notes' => $made]);
