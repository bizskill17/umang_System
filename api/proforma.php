<?php
/* Proforma invoices: what may be billed, and posting to Tally.
   A Bill proforma is made from the items of jobs that are on delivery challans, and from the charges of approved quotations. The accountant posts one or more of them in Tally as one
   tax invoice; this locks them. An Advance proforma only asks for money, so it is never posted. */
if (!defined('UMANG_VENDOR_FINANCE')) exit;
const PF_TOL = 0.5; // rupees, for rounding

/* Amount before GST already on proformas for each quotation line ("quotation:line"), leaving one proforma out. */
function pfBilled(string $needle, string $except = '', bool $postedOnly = false): array {
    $o = [];
    foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='proformas' AND body LIKE ?", ['%' . $needle . '%'])->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if ($r['id'] === $except) continue;
        $p = json_decode($r['body'], true); if (($p['status'] ?? '') === 'Canceled' || ($p['type'] ?? '') !== 'Bill' || ($postedOnly && ($p['status'] ?? '') !== 'Posted')) continue;
        foreach ((array)($p['lines'] ?? []) as $l) $o[(string)($l['src'] ?? '')] = ($o[(string)($l['src'] ?? '')] ?? 0) + (float)($l['base'] ?? 0);
    }
    return $o;
}
/* What was credited for each item or charge: by all credit notes of the project, or only by those made for returned goods. */
function pfCredited(string $pid, string $kind = ''): array { $o = []; if ($pid !== '') foreach (query("SELECT body FROM umang_documents WHERE collection_path='credit_notes' AND body LIKE ?", ['%"' . $pid . '"%'])->fetchAll(PDO::FETCH_COLUMN) as $raw) { $c = json_decode($raw, true); if (($c['project_id'] ?? '') === $pid && ($c['status'] ?? '') !== 'Canceled' && ($kind === '' || ($c['kind'] ?? '') === $kind)) foreach ((array)($c['lines'] ?? []) as $l) $o[$l['src'] ?? ''] = ($o[$l['src'] ?? ''] ?? 0) + (float)$l['base']; } return $o; }
/* Part of each item or charge that will never be billed: returned goods or a canceled order. */
function pfWaived(string $pid): array { $o = []; if ($pid !== '') foreach (query("SELECT body FROM umang_documents WHERE collection_path='bill_waivers' AND body LIKE ?", ['%"' . $pid . '"%'])->fetchAll(PDO::FETCH_COLUMN) as $raw) { $w = json_decode($raw, true); if (($w['project_id'] ?? '') === $pid && ($w['status'] ?? '') === 'Active') $o[$w['src']] = ($o[$w['src']] ?? 0) + (float)$w['base']; } return $o; }
function pfLines(array $q): array { $o = []; foreach (array_values((array)($q['items'] ?? [])) as $i => $it) $o[(string)(($it['lk'] ?? '') === '' ? $i : $it['lk'])] = $it; return $o; }
function pfQuotations(string $pid): array {
    $own = (string)((document('projects', $pid) ?? [])['quotation_id'] ?? ''); $o = [];
    foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='quotations' AND (id=? OR body LIKE ?)", [$own, '%"' . $pid . '"%'])->fetchAll(PDO::FETCH_ASSOC) as $r) { $q = json_decode($r['body'], true); if ($r['id'] === $own || ($q['project_id'] ?? '') === $pid) $o[$r['id']] = $q; }
    return $o;
}
/* Called for every proforma saved from a form. */
function pfValidate(string $id, array &$b, ?array $old): void {
    if ($old && ($old['status'] ?? '') === 'Posted') businessError('This proforma is posted in Tally and locked.');
    if ($old && ($old['status'] ?? '') === 'Canceled') businessError('This proforma is canceled.');
    if ((float)($b['received'] ?? 0) != (float)($old['received'] ?? 0)) businessError('Money is recorded from Add Receipt.');
    if ((float)($old['received'] ?? 0) > 0) businessError('Money is received against this proforma, so it is locked. Reverse the receipt first.');
    if (!in_array($b['status'] ?? '', ['Not Sent', 'Sent', 'Pending Tally', 'Canceled'], true)) businessError('Post a proforma from Pending Tally Posting.');
    if (!in_array($b['type'] ?? '', ['Bill', 'Advance'], true)) businessError('Choose Bill or Advance.');
    $p = document('projects', (string)($b['project_id'] ?? '')); if (!$p) businessError('Choose a project.');
    if ($old && (($old['project_id'] ?? '') !== $b['project_id'] || ($old['type'] ?? '') !== $b['type'] || ($old['no'] ?? '') !== ($b['no'] ?? ''))) businessError('The project, type and number of a proforma can\'t be changed.');
    if (!$old && trim((string)($b['no'] ?? '')) !== '') foreach (query("SELECT body FROM umang_documents WHERE collection_path='proformas' AND body LIKE ?", ['%' . trim(json_encode((string)$b['no'], JSON_UNESCAPED_UNICODE), '"') . '%'])->fetchAll(PDO::FETCH_COLUMN) as $raw) if ((json_decode($raw, true)['no'] ?? '') === $b['no']) businessError('This proforma number is already used. Save again.');
    $b['customer_id'] = $p['customer_id'] ?? '';
    if ($b['status'] === 'Canceled') return;
    if (isFoc(document('projects', (string)$b['project_id'], true))) businessError('This project is free of cost (' . $p['purpose'] . '), so billing is not required.');
    if ($b['type'] === 'Advance') { if (!((float)($b['total'] ?? 0) > 0)) businessError('Enter the advance amount.'); return; }
    // Only a change of the lines is checked again: marking it sent must not fail because the quotation is being revised.
    if ($old && ($old['lines'] ?? []) == ($b['lines'] ?? [])) return;
    if (empty($b['lines']) || !is_array($b['lines'])) businessError('Add at least one item or charge.');
    $firm = null; $sum = []; $sub = 0; $gst = 0; $wv = pfWaived((string)$b['project_id']); $D = $go = $all = null;
    foreach ($b['lines'] as $l) {
        if (djOwn((string)($l['src'] ?? ''))) { // an item of a job, a design or a typed one: its own rate, and only what is on delivery challans
            $src = (string)$l['src']; if ($D === null) { document('project_rates', (string)$b['project_id'], true); $D = djLines((string)$b['project_id']); $go = djReady((string)$b['project_id']); $ah = djAhead((string)$b['project_id']); $back = pfCredited((string)$b['project_id'], 'return'); $Q = pfQuotations((string)$b['project_id']); ksort($Q, SORT_STRING); } $it = $D[$src] ?? null; $q = null;
            foreach ($Q as $qi => $x) if (($x['status'] ?? '') === 'Approved' && ($q === null || ($p['quotation_id'] ?? '') === (string)$qi)) $q = $x;
            if (!$it) businessError('An item on this proforma is not in a job of this project.'); if (!$q) businessError('This project has no approved quotation now, so it can\'t be billed.');
            if (empty($it['rated'])) businessError('Fill the rate of every item in Draft Proforma first.');
            if ($firm !== null && $firm !== ($q['firm_id'] ?? '')) businessError('Items of different firms can\'t be on one proforma.'); $firm = $q['firm_id'] ?? '';
            $amt = (float)($l['base'] ?? 0); if (!is_finite($amt) || $amt <= 0) businessError('Enter an amount above zero for every item.'); if (isset($sum[$src])) businessError('An item is on this proforma twice.'); $sum[$src] = $amt;
            $all ??= pfBilled('"' . $b['project_id'] . '"', $id); $bl = ($all[$src] ?? 0) + ($ah[$src] ?? 0); $max = $it['base'] * min(1, max(0, $go[$src] ?? 0) / max(1e-9, $it['qty']));
            if ($amt > min($it['base'] - ($wv[$src] ?? 0), $max + ($back[$src] ?? 0)) - $bl + PF_TOL) businessError('An item can be billed only after it is on a delivery challan. Open the proforma again.');
            $sub += $amt; $gst += (float)($l['gst'] ?? 0); if (abs((float)($l['gst'] ?? 0) - $amt * (float)$it['gst_pct'] / 100) > 0.05) businessError('The GST of an item is not right. Open the proforma again.');
            continue;
        }
        [$qid, $lk] = array_pad(explode(':', (string)($l['src'] ?? ''), 2), 2, ''); $q = document('quotations', $qid, true); $it = $q ? (pfLines($q)[$lk] ?? null) : null;
        if (!$q || !$it || !(($q['project_id'] ?? '') === $b['project_id'] || ($p['quotation_id'] ?? '') === $qid)) businessError('An item on this proforma is not in the project\'s quotations.');
        if (($q['status'] ?? '') !== 'Approved') businessError('Quotation ' . ($q['no'] ?? '') . ' is not approved now, so it can\'t be billed.');
        if (($it['chk'] ?? '') === 'pending') businessError('A charge must be checked before it is billed.');
        if (!$it = djQuoteLine((string)$b['project_id'], (string)$l['src'], $it)) businessError('Items are billed from the job now, after their delivery challan. Open the proforma again.');
        if ($firm !== null && $firm !== ($q['firm_id'] ?? '')) businessError('Items of different firms can\'t be on one proforma.'); $firm = $q['firm_id'] ?? '';
        $amt = (float)($l['base'] ?? 0); if (!is_finite($amt) || $amt <= 0) businessError('Enter an amount above zero for every item.');
        if (isset($sum[$l['src']])) businessError('An item is on this proforma twice.');
        $sum[$l['src']] = $amt; $left = (float)($it['base'] ?? 0) - (pfBilled($qid . ':', $id)[$l['src']] ?? 0) - ($wv[$l['src']] ?? 0);
        if ($amt > $left + PF_TOL) businessError('The amount is more than what is left to bill.');
        $sub += $amt; $gst += (float)($l['gst'] ?? 0);
        if (abs((float)($l['gst'] ?? 0) - $amt * (float)($it['gst_pct'] ?? 0) / 100) > 0.05) businessError('The GST of an item is not right. Open the proforma again.');
    }
    $b['firm_id'] = $firm;
    if (abs($sub - (float)($b['subtotal'] ?? 0)) > 0.05 || abs($gst - (float)($b['gst'] ?? 0)) > 0.05 || abs($sub + $gst + (float)($b['round_off'] ?? 0) - (float)($b['total'] ?? 0)) > 0.05 || abs((float)($b['round_off'] ?? 0)) > 10) businessError('The proforma total is not right. Open it again.');
}
/* A quotation can't drop below what is already on proformas. */
function pfQuotationGuard(string $id, array $new, array $old): void {
    $used = pfBilled($id . ':'); if (!$used) return; $now = pfLines($new);
    foreach ($used as $src => $amt) { $a = explode(':', $src, 2); if ($a[0] !== $id) continue; $it = $now[$a[1]] ?? null; if (!$it || (float)($it['base'] ?? 0) < $amt - PF_TOL) businessError('An item can\'t go below the amount already on proforma invoices (' . number_format($amt, 2) . ' before GST). Edit or cancel the proforma first.'); }
}
/* An invoice made from proformas is changed only by unlocking it. */
function pfInvoiceGuard(array $new, array $old): void {
    if (empty($old['proforma_ids'])) return;
    foreach (['no', 'date', 'before', 'gst', 'after', 'status', 'project_id', 'customer_id', 'proforma_ids'] as $k) if (($new[$k] ?? null) != ($old[$k] ?? null)) businessError('This invoice is posted in Tally and locked.');
}

if ($action !== 'proforma') return;
$cmd = (string)($input['cmd'] ?? '');
if (!seesAndWrites(['invoices.pending-tally', 'invoices.add', 'invoices.add-proforma'], ['invoices'])) reject('You do not have permission to post proformas in Tally.', 403);
$now = gmdate('Y-m-d\TH:i:s\Z'); $by = (string)($input['by'] ?? '');
txBegin();
query('INSERT IGNORE INTO umang_leases(lease_key,holder,expires_at) VALUES(?,?,0)', ['tally-posting', '']); query('SELECT holder FROM umang_leases WHERE lease_key=? FOR UPDATE', ['tally-posting'])->fetchColumn();
if ($cmd === 'post') {
    $ids = array_values(array_unique(array_filter(array_map('strval', (array)($input['ids'] ?? []))))); if (!$ids || count($ids) > 50) vfFail('Select the proformas to post.');
    $no = trim((string)($input['no'] ?? '')); if ($no === '' || mb_strlen($no) > 60) vfFail('Enter the Tally Invoice No.');
    $date = vfDate($input['date'] ?? ''); $amount = vfMoney($input['amount'] ?? '') / 100; if ($amount <= 0) vfFail('Enter the Tally Invoice Amount.');
    $pdf = vfAttachment($input['pdf'] ?? null); $reason = trim((string)($input['reason'] ?? ''));
    $list = []; foreach ($ids as $id) {
        $p = document('proformas', $id, true); if (!$p) vfFail('A selected proforma no longer exists.');
        if (($p['type'] ?? '') !== 'Bill' || ($p['status'] ?? '') !== 'Pending Tally') vfFail('Proforma ' . ($p['no'] ?? '') . ' is not waiting for Tally posting. Refresh and select again.');
        if ($list) { $f = reset($list); foreach (['customer_id' => 'client', 'firm_id' => 'firm', 'project_id' => 'project'] as $k => $w) if (($p[$k] ?? '') !== ($f[$k] ?? '')) vfFail('One tax invoice can cover proformas of the same client, firm and project only. The ' . $w . ' is different.'); }
        $list[$id] = $p;
    }
    $first = reset($list); $before = 0; $gst = 0; $total = 0; foreach ($list as $p) { $before += (float)$p['subtotal']; $gst += (float)$p['gst']; $total += (float)$p['total']; }
    if (abs($amount - $total) > 1.005 && $reason === '') vfFail('The Tally amount differs from the proforma total ' . number_format($total, 2) . '. Enter the reason.');
    $fy = fn($d) => (int)substr($d, 0, 4) - ((int)substr($d, 5, 2) >= 4 ? 0 : 1);
    foreach (vfRows('invoices') as $i) if (($i['status'] ?? '') !== 'Canceled' && strcasecmp(trim((string)($i['no'] ?? '')), $no) === 0 && ($i['firm_id'] ?? $first['firm_id']) === $first['firm_id'] && $fy((string)($i['date'] ?? $date)) === $fy($date)) vfFail('Tally Invoice No. ' . $no . ' is already used for this firm in this year.');
    $inv = bin2hex(random_bytes(16)); $log = ['no' => $no, 'date' => $date, 'amount' => $amount, 'invoice_id' => $inv, 'by' => $by, 'at' => $now];
    foreach ($list as $id => $p) { $p['status'] = 'Posted'; $p['tally'] = $log; $p['upd_by'] = $user['id']; $p['upd_at'] = $now; vfPut('proformas', $id, $p); }
    // Full when nothing of the project's approved quotations is left to post.
    $left = 0; $wv = pfWaived((string)$first['project_id']); foreach (pfQuotations((string)$first['project_id']) as $qid => $q) { if (($q['status'] ?? '') === 'Canceled' || ($q['mode'] ?? '') === 'upload') continue; if (($q['status'] ?? '') !== 'Approved') { $left += 1000; continue; } $done = pfBilled($qid . ':', '', true); foreach (pfLines($q) as $lk => $it) { $it = djQuoteLine((string)$first['project_id'], $qid . ':' . $lk, $it); if ($it) $left += max(0, (float)($it['base'] ?? 0) - ($done[$qid . ':' . $lk] ?? 0) - ($wv[$qid . ':' . $lk] ?? 0) - PF_TOL); } }
    if ($dl = djLines((string)$first['project_id'])) { $done = pfBilled('"' . $first['project_id'] . '"', '', true); $ah = djAhead((string)$first['project_id']); foreach ($dl as $src => $it) $left += empty($it['rated']) ? 1000 : max(0, $it['base'] - ($done[$src] ?? 0) - ($wv[$src] ?? 0) - ($ah[$src] ?? 0) - PF_TOL); }
    $body = ['no' => $no, 'date' => $date, 'project_id' => $first['project_id'], 'customer_id' => $first['customer_id'], 'firm_id' => $first['firm_id'], 'bill_type' => $left > 0 ? 'Part' : 'Full', 'before' => round($before, 2), 'gst' => round($gst, 2), 'round_off' => round($amount - $before - $gst, 2), 'after' => round($amount, 2),
        'follow_required' => 'Yes', 'pdf' => $pdf, 'notes' => $reason, 'paid' => 0, 'payment' => 'Not Yet Paid', 'status' => 'Active', 'proforma_ids' => $ids, 'proforma_nos' => array_values(array_map(fn($p) => $p['no'] ?? '', $list)), 'posted_by' => $by, 'createdAt' => $now, 'updatedAt' => $now, 'rec_by' => $user['id'], 'rec_at' => $now];
    vfPut('invoices', $inv, $body); txCommit();
    try { msgOnWrite('invoices', $inv, null, $body); } catch (Throwable $e) { error_log('Umang messaging queue: ' . get_class($e)); }
    reply(['ok' => true, 'invoice_id' => $inv, 'bill_type' => $body['bill_type']]);
}
if ($cmd === 'unlock') {
    if (!canManageUsers()) vfFail('Only an admin can unlock a posted invoice.');
    $id = (string)($input['invoice_id'] ?? ''); $reason = trim((string)($input['reason'] ?? '')); if ($reason === '') vfFail('Enter the reason.');
    $i = document('invoices', $id, true); if (!$i || empty($i['proforma_ids']) || ($i['status'] ?? '') === 'Canceled') vfFail('This invoice can\'t be unlocked.');
    if ((float)($i['paid'] ?? 0) > 0 || !empty($i['payment_updated'])) vfFail('A payment is recorded on this invoice, so it can\'t be unlocked.');
    foreach (rcLike2('credit_notes', $id) as $c) if (($c['invoice_id'] ?? '') === $id && ($c['status'] ?? '') !== 'Canceled') vfFail('Credit note ' . $c['no'] . ' is made for this invoice, so it can\'t be unlocked.');
    $i['status'] = 'Canceled'; $i['cancel'] = ['by' => $by, 'at' => $now, 'reason' => $reason]; vfPut('invoices', $id, $i);
    foreach ((array)$i['proforma_ids'] as $pid) { $p = document('proformas', (string)$pid, true); if (!$p) continue; $p['tally_log'] = array_merge((array)($p['tally_log'] ?? []), [($p['tally'] ?? []) + ['canceled_at' => $now, 'canceled_by' => $by, 'reason' => $reason]]); $p['tally'] = null; $p['status'] = 'Pending Tally'; vfPut('proformas', (string)$pid, $p); }
    // An earlier Full invoice of the project is no longer the last one.
    txCommit(); reply(['ok' => true]);
}
vfFail('Unknown proforma action.');
