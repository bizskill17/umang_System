<?php
/* Client money: receipts, how they are adjusted against invoices, advances, TDS and opening balances.
   receipts            money that came in (type Receipt) or an advance held before the app started (type Opening)
   receipt_allocations one row per invoice a receipt settles: money (amount) and tax the client deducted (tds)
   client_openings     one per client and firm; its unpaid old invoices are kept as invoices marked "opening"
   What a client owes on an invoice always comes from the active allocations, never from a typed figure. */
if (!defined('UMANG_VENDOR_FINANCE')) exit;
function rcCents(mixed $v): int { return (int)round((float)$v * 100); }
function rcLike(string $path, string $id): array {
    $o = []; if ($id === '') return $o;
    foreach (query('SELECT id,body FROM umang_documents WHERE collection_path=? AND body LIKE ?', [$path, '%"' . $id . '"%'])->fetchAll(PDO::FETCH_ASSOC) as $r) $o[$r['id']] = json_decode($r['body'], true) + ['id' => $r['id']];
    return $o;
}
function rcAllocs(string $field, string $id): array { return array_filter(rcLike('receipt_allocations', $id), fn($a) => ($a[$field] ?? '') === $id && ($a['status'] ?? '') === 'Active'); }
function rcFirm(array $i): string { $f = (string)($i['firm_id'] ?? ''); return $f !== '' ? $f : (string)((document('projects', (string)($i['project_id'] ?? '')) ?? [])['firm_id'] ?? ''); }
/* Money and TDS already settled on an invoice, in paise. Payments typed before receipts existed still count. */
function rcCredit(string $inv): int { $c = 0; foreach (rcAllocs('invoice_id', $inv) as $a) if (($a['kind'] ?? '') === 'credit') $c += rcCents($a['amount'] ?? 0); return $c; }
function rcSettled(string $inv): array {
    $m = 0; $t = 0; $d = ''; foreach (rcAllocs('invoice_id', $inv) as $a) { $m += rcCents($a['amount'] ?? 0); $t += rcCents($a['tds'] ?? 0); $d = max($d, (string)($a['date'] ?? '')); }
    foreach (rcLike('payments', $inv) as $p) if (($p['invoice_id'] ?? '') === $inv && ($p['amount'] ?? 0) > 0) { $m += rcCents($p['amount']); $d = max($d, (string)($p['date'] ?? '')); }
    return [$m, $t, $d];
}
function rcRefresh(string $inv): void {
    $i = document('invoices', $inv, true); if (!$i) return; [$m, $t, $d] = rcSettled($inv); $all = $m + $t; $full = $all >= rcCents($i['after'] ?? 0);
    $i['paid'] = $all / 100; $i['tds'] = $t / 100; $i['credit'] = rcCredit($inv) / 100; $i['payment'] = $full ? 'Fully Paid' : ($all > 0 ? 'Partly Paid' : 'Not Yet Paid'); $i['payment_updated'] = $all > 0; $i['paid_date'] = $full ? $d : '';
    if ($full) $i['next_fu'] = '';
    vfPut('invoices', $inv, $i);
}
function rcFree(array $r): int { if (($r['status'] ?? '') !== 'Active') return 0; $u = 0; foreach (rcAllocs('receipt_id', $r['id']) as $a) $u += rcCents($a['amount'] ?? 0); return rcCents($r['amount']) - $u; }
/* A record saved from an ordinary form can't change what is paid. */
function rcInvoiceGuard(array $new, ?array $old): void {
    foreach (['paid' => 0, 'tds' => 0, 'credit' => 0] as $k => $z) if (rcCents($new[$k] ?? $z) !== rcCents($old[$k] ?? $z)) businessError('Money is recorded from Add Receipt, not on the invoice. Refresh the page and try again.');
    if (!$old) return; if (($new['payment'] ?? '') !== ($old['payment'] ?? '')) businessError('The payment status follows the receipts. Refresh the page and try again.');
    if (!empty($old['opening']) || rcCents($old['paid'] ?? 0) > 0) foreach (['no', 'date', 'before', 'gst', 'after', 'status', 'project_id', 'customer_id', 'firm_id', 'opening'] as $k) if (($new[$k] ?? null) != ($old[$k] ?? null)) businessError(!empty($old['opening']) ? 'This is an opening balance and is locked.' : 'This invoice has money received on it and is locked.');
}
if ($action !== 'receipt') return;

$cmd = (string)($input['cmd'] ?? ''); $now = gmdate('Y-m-d\TH:i:s\Z'); $by = (string)($input['by'] ?? ''); $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
$pay = ['add-receipt', 'receipt-master', 'client-advances', 'not-yet-paid', 'partly-paid', 'follow-up-again'];
$need = ['save' => $pay, 'adjust' => $pay, 'undo' => $pay, 'reverse' => $pay, 'cert' => array_merge($pay, ['tds-pending']), 'uncert' => array_merge($pay, ['tds-pending']), 'refund' => $pay, 'refund_undo' => $pay, 'post' => ['pending-tally', 'add'], 'unlock' => ['pending-tally', 'add'], 'opening' => ['opening-balances'], 'opening_cancel' => ['opening-balances']][$cmd] ?? null;
if ($need === null) reject('Unknown receipt action.');
$allowed = $user['allowed_views'] ?? null;
if (empty($user['owner']) && is_array($allowed) && !array_intersect(array_map(fn($x) => 'invoices.' . $x, $need), $allowed)) reject('You do not have permission to record client money.', 403);
$fyOf = fn(string $d): string => (function (int $y) { return substr((string)$y, 2) . '/' . substr((string)($y + 1), 2); })((int)substr($d, 0, 4) - ((int)substr($d, 5, 2) >= 4 ? 0 : 1));
$past = function (mixed $v, string $what) use ($today): string { $d = vfDate($v); if ($d > $today) vfFail($what . ' can\'t be in the future.'); return $d; };
$text = function (string $k, int $max = 500) use ($input): string { $s = trim((string)($input[$k] ?? '')); if (mb_strlen($s) > $max) vfFail('Some text is too long.'); return $s; };
$party = function () use ($input): array {
    $c = (string)($input['customer_id'] ?? ''); $f = (string)($input['firm_id'] ?? '');
    if (!document('masters/customers/rows', $c)) vfFail('Choose a client.'); if (!document('masters/firm/rows', $f)) vfFail('Choose a firm.'); return [$c, $f];
};
/* Checks the invoices chosen: same client and firm, and never more than what is still owed. Returns [invoice id => [money, tds]] in paise. */
$lines = function (string $c, string $f) use ($input): array {
    $out = []; $list = $input['lines'] ?? []; if (!is_array($list) || count($list) > 200) vfFail('Choose up to 200 invoices at a time.');
    foreach ($list as $l) {
        $id = (string)($l['invoice_id'] ?? ''); $m = vfMoney($l['amount'] ?? 0); $t = vfMoney($l['tds'] ?? 0); if ($m + $t === 0) continue;
        if (isset($out[$id])) vfFail('An invoice is chosen twice.'); $i = document('invoices', $id, true);
        if (!$i || ($i['status'] ?? '') === 'Canceled') vfFail('A chosen invoice no longer exists. Refresh and try again.');
        if (($i['customer_id'] ?? '') !== $c || rcFirm($i) !== $f) vfFail('Invoice ' . ($i['no'] ?? '') . ' is of a different client or firm.');
        [$pm, $pt] = rcSettled($id); $left = rcCents($i['after'] ?? 0) - $pm - $pt;
        if ($m + $t > $left) vfFail('Invoice ' . ($i['no'] ?? '') . ' has only ' . number_format($left / 100, 2) . ' left, including TDS.');
        $out[$id] = [$m, $t];
    }
    return $out;
};
$alloc = function (string $rid, string $inv, int $m, int $t, array $x) use ($now, $user): void {
    vfPut('receipt_allocations', bin2hex(random_bytes(16)), $x + ['receipt_id' => $rid, 'invoice_id' => $inv, 'amount' => $m / 100, 'tds' => $t / 100, 'status' => 'Active', 'cert' => null, 'createdAt' => $now, 'updatedAt' => $now, 'rec_by' => $user['id'], 'rec_at' => $now]);
};
$close = function (array $a, string $status, string $reason) use ($now, $by): void { $id = $a['id']; $a['status'] = $status; $a['undo'] = ['by' => $by, 'at' => $now, 'reason' => $reason]; $a['updatedAt'] = $now; vfPut('receipt_allocations', $id, $a); };
$proforma = function (string $pid) use ($now): void { // how much of an advance proforma has come in
    $p = $pid === '' ? null : document('proformas', $pid, true); if (!$p) return; $s = 0; $d = '';
    foreach (rcLike('receipts', $pid) as $r) if (($r['proforma_id'] ?? '') === $pid && ($r['status'] ?? '') === 'Active') { $s += rcCents($r['amount']); $d = max($d, (string)$r['date']); }
    $p['received'] = $s / 100; $p['received_date'] = $d; $p['updatedAt'] = $now; vfPut('proformas', $pid, $p);
};
$receipt = function (string $id) : array { $r = document('receipts', $id, true); if (!$r) vfFail('This receipt no longer exists.'); return $r + ['id' => $id]; };

txBegin();
query('INSERT IGNORE INTO umang_leases(lease_key,holder,expires_at) VALUES(?,?,0)', ['client-receipts', '']); query('SELECT holder FROM umang_leases WHERE lease_key=? FOR UPDATE', ['client-receipts'])->fetchColumn();

if ($cmd === 'save') {
    $id = (string)($input['id'] ?? ''); $old = $id !== '' ? $receipt($id) : null; [$c, $f] = $party();
    if ($old) {
        if (($old['type'] ?? '') !== 'Receipt' || $old['status'] !== 'Active') vfFail('This receipt can\'t be edited.');
        if (!empty($old['tally'])) vfFail('This receipt is posted in Tally and locked.');
        if ($old['customer_id'] !== $c || $old['firm_id'] !== $f) vfFail('The client and firm of a receipt can\'t be changed. Reverse it and make a new one.');
        foreach (rcAllocs('receipt_id', $id) as $a) { if (($a['via'] ?? '') === 'refund') vfFail('Its advance was refunded to the client. Undo the refund first.'); if (($a['via'] ?? '') === 'adjust') vfFail('Its advance was adjusted later. Undo that adjustment first.'); if (!empty($a['cert'])) vfFail('A TDS certificate is recorded against it. Remove the certificate first.'); }
    }
    $date = $past($input['date'] ?? '', 'The receipt date'); $amount = vfMoney($input['amount'] ?? 0); $mode = $text('mode', 40); $ref = $text('ref', 100);
    if ($amount > 0 && !in_array($mode, ['NEFT / RTGS / IMPS', 'UPI', 'Cheque', 'Cash', 'Other'], true)) vfFail('Choose how the money came.');
    if ($amount > 0 && $mode !== 'Cash' && $ref === '') vfFail('Enter the cheque or transaction number.');
    $touched = []; if ($old) foreach (rcAllocs('receipt_id', $id) as $a) { $close($a, 'Replaced', 'Receipt edited'); $touched[$a['invoice_id']] = 1; }
    $l = $lines($c, $f); $used = 0; $tds = 0; foreach ($l as [$m, $t]) { $used += $m; $tds += $t; }
    if ($amount === 0 && $tds === 0) vfFail('Enter the amount received.');
    if ($used > $amount) vfFail('The invoices add up to more than the amount received.');
    if ($ref !== '') foreach (rcLike('receipts', $c) as $r) if ($r['id'] !== $id && ($r['status'] ?? '') === 'Active' && ($r['customer_id'] ?? '') === $c && ($r['firm_id'] ?? '') === $f && strcasecmp((string)($r['ref'] ?? ''), $ref) === 0 && rcCents($r['amount']) === $amount) vfFail('This money is already recorded as ' . $r['no'] . ' (same number and amount).');
    $pid = $old ? (string)($old['proforma_id'] ?? '') : (string)($input['proforma_id'] ?? '');
    if ($pid !== '') { $p = document('proformas', $pid, true); if (!$p || ($p['type'] ?? '') !== 'Advance' || ($p['status'] ?? '') === 'Canceled' || ($p['customer_id'] ?? '') !== $c || ($p['firm_id'] ?? '') !== $f) vfFail('This money doesn\'t match the advance proforma.'); }
    $fy = $fyOf($date); if ($old && $old['fy'] !== $fy) vfFail('The date must stay in the same financial year, because the voucher number is of that year.');
    $b = ['customer_id' => $c, 'firm_id' => $f, 'date' => $date, 'amount' => $amount / 100, 'mode' => $amount > 0 ? $mode : 'TDS only', 'ref' => $ref, 'proof' => vfAttachment($input['proof'] ?? null), 'remarks' => $text('remarks', 4000), 'rem_auto' => !empty($input['rem_auto']), 'by' => $by, 'updatedAt' => $now];
    if ($old) { $keep = ['at' => $now, 'by' => $by]; foreach (['date', 'amount', 'mode', 'ref', 'remarks'] as $k) $keep[$k] = $old[$k] ?? ''; $b = array_merge($old, $b, ['revision' => (int)($old['revision'] ?? 0) + 1, 'versions' => array_merge((array)($old['versions'] ?? []), [$keep]), 'upd_by' => $user['id'], 'upd_at' => $now]); }
    else {
        $id = bin2hex(random_bytes(16)); $seq = 0; foreach (rcLike('receipts', $f) as $r) if (($r['firm_id'] ?? '') === $f && ($r['fy'] ?? '') === $fy) $seq = max($seq, (int)($r['seq'] ?? 0)); $seq++;
        $short = strtoupper(trim((string)((document('masters/firm/rows', $f) ?? [])['short_name'] ?? '')));
        $b += ['type' => 'Receipt', 'status' => 'Active', 'fy' => $fy, 'seq' => $seq, 'no' => 'RV-' . ($short !== '' ? $short . '-' : '') . $fy . '-' . str_pad((string)$seq, 4, '0', STR_PAD_LEFT), 'proforma_id' => $pid, 'tally' => null, 'revision' => 0, 'createdAt' => $now, 'rec_by' => $user['id'], 'rec_at' => $now];
    }
    vfPut('receipts', $id, $b); foreach ($l as $inv => [$m, $t]) { $alloc($id, (string)$inv, $m, $t, ['customer_id' => $c, 'firm_id' => $f, 'date' => $date, 'by' => $by, 'via' => 'receipt', 'remarks' => '']); $touched[$inv] = 1; }
    foreach (array_keys($touched) as $inv) rcRefresh((string)$inv); $proforma($pid);
    txCommit(); reply(['ok' => true, 'id' => $id, 'no' => $b['no'], 'advance' => ($amount - $used) / 100]);
}
if ($cmd === 'adjust') { // the client's advance is used, oldest money first; no new voucher
    [$c, $f] = $party(); $date = $past($input['date'] ?? '', 'The adjustment date'); $l = $lines($c, $f); if (!$l) vfFail('Enter an amount against at least one invoice.');
    $free = []; $have = 0; $rs = array_filter(rcLike('receipts', $c), fn($r) => ($r['customer_id'] ?? '') === $c && ($r['firm_id'] ?? '') === $f); usort($rs, fn($a, $b) => [$a['date'], $a['createdAt'] ?? ''] <=> [$b['date'], $b['createdAt'] ?? '']);
    foreach ($rs as $r) { $x = rcFree($r); if ($x > 0) { $free[] = [$r['id'], $x, (string)$r['date'], ($r['type'] ?? '') === 'Credit' ? ['kind' => 'credit'] : []]; $have += $x; } }
    $want = 0; foreach ($l as [$m]) $want += $m; if ($want > $have) vfFail('Only ' . number_format($have / 100, 2) . ' advance is available for this client and firm.');
    $x = ['customer_id' => $c, 'firm_id' => $f, 'date' => $date, 'by' => $by, 'via' => 'adjust', 'remarks' => $text('remarks', 4000)];
    foreach ($l as $inv => [$m, $t]) {
        if ($m === 0) vfFail('Enter the advance amount for every chosen invoice. TDS alone is recorded from Add Receipt.');
        while ($m > 0) { if ($free[0][2] > $date) vfFail('The adjustment date can\'t be before the money came in.'); $take = min($m, $free[0][1]); $alloc($free[0][0], (string)$inv, $take, $t, $x + $free[0][3]); $t = 0; $m -= $take; $free[0][1] -= $take; if ($free[0][1] === 0) array_shift($free); }
        rcRefresh((string)$inv);
    }
    txCommit(); reply(['ok' => true, 'left' => ($have - $want) / 100]);
}
if ($cmd === 'refund') { // advance paid back to the client, oldest money first
    [$c, $f] = $party(); $date = $past($input['date'] ?? '', 'The refund date'); $want = vfMoney($input['amount'] ?? 0); $mode = $text('mode', 40); $ref = $text('ref', 100); if ($want <= 0) vfFail('Enter the refund amount.'); if ($mode === '' || ($mode !== 'Cash' && $ref === '')) vfFail('Enter the mode and the transaction number.');
    $rs = array_filter(rcLike('receipts', $c), fn($r) => ($r['customer_id'] ?? '') === $c && ($r['firm_id'] ?? '') === $f && $r['date'] <= $date); usort($rs, fn($a, $b) => [$a['date'], $a['createdAt'] ?? ''] <=> [$b['date'], $b['createdAt'] ?? '']); $have = array_sum(array_map('rcFree', $rs)); if ($want > $have) vfFail('Only ' . number_format($have / 100, 2) . ' advance was held on that date.');
    [$no] = vfNumber('RF', $f, $date); $x = ['customer_id' => $c, 'firm_id' => $f, 'date' => $date, 'by' => $by, 'via' => 'refund', 'refund_no' => $no, 'mode' => $mode, 'ref' => $ref, 'proof' => vfAttachment($input['proof'] ?? null), 'remarks' => $text('remarks', 1000)];
    foreach ($rs as $r) { $t = min($want, rcFree($r)); if ($t <= 0) continue; $alloc($r['id'], '', $t, 0, $x); $want -= $t; if ($want <= 0) break; } txCommit(); reply(['ok' => true, 'no' => $no]);
}
if ($cmd === 'refund_undo') {
    $reason = $text('reason'); if ($reason === '') vfFail('Enter the reason.'); $no = $text('no', 60); $n = 0; foreach (rcLike('receipt_allocations', (string)($input['firm_id'] ?? '')) as $a) if (($a['refund_no'] ?? '') === $no && $no !== '' && $a['status'] === 'Active') { $close($a, 'Undone', $reason); $n++; } if (!$n) vfFail('This refund is already undone.'); txCommit(); reply(['ok' => true]);
}
if ($cmd === 'undo') {
    $reason = $text('reason'); if ($reason === '') vfFail('Enter the reason.'); $a = document('receipt_allocations', (string)($input['id'] ?? ''), true);
    if (!$a || $a['status'] !== 'Active') vfFail('This adjustment is already undone.'); if (in_array($a['via'] ?? '', ['credit', 'refund'], true)) vfFail('This belongs to a credit note or refund and is changed there.'); if (!empty($a['cert'])) vfFail('A TDS certificate is recorded against it. Remove the certificate first.');
    $close($a + ['id' => (string)$input['id']], 'Undone', $reason); rcRefresh($a['invoice_id']); txCommit(); reply(['ok' => true]);
}
if ($cmd === 'reverse') { // bounced cheque or wrong entry: the invoices are owed again
    $r = $receipt((string)($input['id'] ?? '')); $reason = $text('reason'); if ($reason === '') vfFail('Enter the reason.');
    if ($r['status'] !== 'Active' || $r['type'] !== 'Receipt') vfFail('This receipt can\'t be reversed.'); $date = $past($input['date'] ?? '', 'The date'); if ($date < $r['date']) vfFail('The date can\'t be before the receipt date.');
    $as = rcAllocs('receipt_id', $r['id']); foreach ($as as $a) if (($a['via'] ?? '') === 'refund') vfFail('Part of it was refunded to the client. Undo the refund first.'); foreach ($as as $a) if (!empty($a['cert'])) vfFail('A TDS certificate is recorded against it. Remove the certificate first.');
    $r['status'] = 'Reversed'; $r['reversal'] = ['date' => $date, 'reason' => $reason, 'by' => $by, 'at' => $now]; $r['updatedAt'] = $now; vfPut('receipts', $r['id'], $r);
    foreach ($as as $a) $close($a, 'Reversed', $reason); foreach (array_unique(array_column($as, 'invoice_id')) as $inv) rcRefresh($inv); $proforma((string)($r['proforma_id'] ?? ''));
    txCommit(); reply(['ok' => true, 'invoices' => count($as)]);
}
if ($cmd === 'post') {
    $r = $receipt((string)($input['id'] ?? '')); if ($r['status'] !== 'Active' || $r['type'] !== 'Receipt' || !empty($r['tally'])) vfFail('This receipt is not waiting for Tally posting. Refresh the page.');
    $no = $text('no', 60); if ($no === '') vfFail('Enter the Tally Receipt No.'); $date = $past($input['date'] ?? '', 'The Tally date');
    foreach (rcLike('receipts', $r['firm_id']) as $x) if (($x['status'] ?? '') === 'Active' && ($x['firm_id'] ?? '') === $r['firm_id'] && !empty($x['tally']) && strcasecmp((string)$x['tally']['no'], $no) === 0 && $fyOf($x['tally']['date']) === $fyOf($date)) vfFail('Tally Receipt No. ' . $no . ' is already used for ' . $x['no'] . '.');
    $r['tally'] = ['no' => $no, 'date' => $date, 'by' => $by, 'at' => $now]; $r['updatedAt'] = $now; vfPut('receipts', $r['id'], $r); txCommit(); reply(['ok' => true]);
}
if ($cmd === 'unlock') {
    if (!canManageUsers()) vfFail('Only an admin can unlock a posted receipt.'); $r = $receipt((string)($input['id'] ?? '')); $reason = $text('reason'); if ($reason === '') vfFail('Enter the reason.');
    if (empty($r['tally']) || $r['status'] !== 'Active') vfFail('This receipt is not locked.');
    $r['tally_log'] = array_merge((array)($r['tally_log'] ?? []), [$r['tally'] + ['unlocked_at' => $now, 'unlocked_by' => $by, 'reason' => $reason]]); $r['tally'] = null; $r['updatedAt'] = $now; vfPut('receipts', $r['id'], $r); txCommit(); reply(['ok' => true]);
}
if ($cmd === 'cert') {
    $ids = array_values(array_unique(array_map('strval', (array)($input['ids'] ?? [])))); if (!$ids || count($ids) > 200) vfFail('Tick the TDS entries this certificate covers.');
    $no = $text('no', 80); if ($no === '') vfFail('Enter the certificate number.'); $file = vfAttachment($input['file'] ?? null); if (!$file) vfFail('Upload the certificate.'); $cert = ['no' => $no, 'date' => $past($input['date'] ?? '', 'The certificate date'), 'file' => $file, 'by' => $by, 'at' => $now]; $c = null;
    foreach ($ids as $id) { $a = document('receipt_allocations', $id, true); if (!$a || $a['status'] !== 'Active' || !((float)$a['tds'] > 0) || !empty($a['cert'])) vfFail('A ticked entry is not waiting for a certificate. Refresh the page.'); if ($c !== null && $c !== $a['customer_id'] . $a['firm_id']) vfFail('One certificate covers one client and one firm only.'); $c = $a['customer_id'] . $a['firm_id']; $a['cert'] = $cert; $a['updatedAt'] = $now; vfPut('receipt_allocations', $id, $a); }
    txCommit(); reply(['ok' => true]);
}
if ($cmd === 'uncert') {
    $id = (string)($input['id'] ?? ''); $reason = $text('reason'); if ($reason === '') vfFail('Enter the reason.'); $a = document('receipt_allocations', $id, true); if (!$a || empty($a['cert'])) vfFail('No certificate is recorded here.');
    $a['cert_log'] = array_merge((array)($a['cert_log'] ?? []), [$a['cert'] + ['removed_at' => $now, 'removed_by' => $by, 'reason' => $reason]]); $a['cert'] = null; $a['updatedAt'] = $now; vfPut('receipt_allocations', $id, $a); txCommit(); reply(['ok' => true]);
}
if ($cmd === 'opening') {
    [$c, $f] = $party(); $date = $past($input['date'] ?? '', 'The opening date'); $oid = md5($c . '|' . $f); $old = document('client_openings', $oid, true);
    if ($old && ($old['status'] ?? '') === 'Active') vfFail('The opening balance of this client and firm is already entered and locked. An admin can cancel it to enter it again.');
    $adv = vfMoney($input['advance'] ?? 0); $list = (array)($input['lines'] ?? []); if (count($list) > 300) vfFail('Enter up to 300 old invoices for one client.'); $rows = []; $seen = []; $sum = 0;
    $taken = []; foreach (vfRows('invoices') as $i) if (($i['status'] ?? '') !== 'Canceled') $taken[strtolower(trim((string)($i['no'] ?? ''))) . '|' . rcFirm($i) . '|' . $fyOf((string)($i['date'] ?? $date))] = 1;
    foreach ($list as $x) {
        $m = vfMoney($x['amount'] ?? 0); if ($m === 0) continue; $no = trim((string)($x['no'] ?? '')); $d = vfDate($x['date'] ?? $date); if ($d > $date) vfFail('Invoice ' . $no . ' is dated after the opening date.');
        if (mb_strlen($no) > 60) vfFail('An invoice number is too long.'); if ($no !== '') { $k = strtolower($no) . '|' . $f . '|' . $fyOf($d); if (isset($seen[$k])) vfFail('Invoice ' . $no . ' is entered twice.'); if (isset($taken[$k])) vfFail('Invoice ' . $no . ' is already in the app.'); $seen[$k] = 1; }
        $rows[] = [$no === '' ? 'Opening Balance' : $no, $d, $m]; $sum += $m;
    }
    if (!$rows && !$adv) vfFail('Enter what the client owes, or the advance held.'); $inv = []; $rid = '';
    foreach ($rows as [$no, $d, $m]) { $id = bin2hex(random_bytes(16)); $inv[] = $id; vfPut('invoices', $id, ['no' => $no, 'date' => $d, 'project_id' => '', 'customer_id' => $c, 'firm_id' => $f, 'bill_type' => '', 'before' => 0, 'gst' => 0, 'after' => $m / 100, 'opening' => true, 'follow_required' => 'Yes', 'notes' => 'Opening balance', 'paid' => 0, 'payment' => 'Not Yet Paid', 'status' => 'Active', 'createdAt' => $now, 'updatedAt' => $now, 'rec_by' => $user['id'], 'rec_at' => $now]); }
    if ($adv) { $rid = bin2hex(random_bytes(16)); vfPut('receipts', $rid, ['type' => 'Opening', 'status' => 'Active', 'no' => 'Opening Advance', 'customer_id' => $c, 'firm_id' => $f, 'date' => $date, 'amount' => $adv / 100, 'mode' => '', 'ref' => '', 'remarks' => 'Advance held before the app started', 'by' => $by, 'createdAt' => $now, 'updatedAt' => $now, 'rec_by' => $user['id'], 'rec_at' => $now]); }
    vfPut('client_openings', $oid, ['customer_id' => $c, 'firm_id' => $f, 'date' => $date, 'owed' => $sum / 100, 'advance' => $adv / 100, 'invoice_ids' => $inv, 'receipt_id' => $rid, 'status' => 'Active', 'by' => $by, 'log' => (array)($old['log'] ?? []), 'createdAt' => $now, 'updatedAt' => $now, 'rec_by' => $user['id'], 'rec_at' => $now]);
    txCommit(); reply(['ok' => true, 'invoices' => count($inv)]);
}
if ($cmd === 'opening_cancel') {
    if (!canManageUsers()) vfFail('Only an admin can change an opening balance.'); $oid = (string)($input['id'] ?? ''); $o = document('client_openings', $oid, true); $reason = $text('reason'); if ($reason === '') vfFail('Enter the reason.');
    if (!$o || ($o['status'] ?? '') !== 'Active') vfFail('This opening balance is already canceled.');
    foreach ($o['invoice_ids'] as $id) { $i = document('invoices', $id, true); if ($i && rcCents($i['paid'] ?? 0) > 0) vfFail('Money is already adjusted against opening invoice ' . $i['no'] . '. Undo that first.'); }
    if (($o['receipt_id'] ?? '') !== '' && rcAllocs('receipt_id', $o['receipt_id'])) vfFail('The opening advance is already adjusted against an invoice. Undo that first.');
    $why = ['by' => $by, 'at' => $now, 'reason' => $reason];
    foreach ($o['invoice_ids'] as $id) { $i = document('invoices', $id, true); if ($i) { $i['status'] = 'Canceled'; $i['cancel'] = $why; vfPut('invoices', $id, $i); } }
    if (($o['receipt_id'] ?? '') !== '') { $r = $receipt($o['receipt_id']); $r['status'] = 'Canceled'; $r['cancel'] = $why; vfPut('receipts', $r['id'], $r); }
    $o['status'] = 'Canceled'; $o['log'] = array_merge((array)($o['log'] ?? []), [['owed' => $o['owed'], 'advance' => $o['advance'], 'date' => $o['date']] + $why]); $o['updatedAt'] = $now; vfPut('client_openings', $oid, $o); txCommit(); reply(['ok' => true]);
}
vfFail('Unknown receipt action.');
