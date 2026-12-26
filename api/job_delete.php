<?php
/* Deletes one job, found by its number, with everything against it: assignments, quality checks, installations, its items on challans and returns, its rates and its messages. A challan or return that has nothing else goes too.
   The project, quotation and designs stay; approved designs come back to Pending Job Creation by themselves. Uploaded files stay, so that the backup can be put back whole.
   Nothing is deleted when the job is billed, credited, on a Work Order that is not canceled, or has a free rework job: the reason is then written in the job's own record of changes, where the owner sees it (View). */
if (!defined('UMANG_VENDOR_FINANCE')) { http_response_code(404); exit; }
function jobDeleteOnce(string $no, string $dir): array {
    $out = ['at' => gmdate('c'), 'no' => $no]; $all = function (string $path, string $id): array { $o = []; foreach (query('SELECT id,body FROM umang_documents WHERE collection_path=? AND body LIKE ? ORDER BY id', [$path, '%' . $id . '%'])->fetchAll(PDO::FETCH_ASSOC) as $r) $o[(string)$r['id']] = json_decode($r['body'], true) ?: []; return $o; };
    $hit = []; foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='jobs'")->fetchAll(PDO::FETCH_ASSOC) as $r) { $j = json_decode($r['body'], true); if (trim((string)($j['no'] ?? '')) === $no) $hit[(string)$r['id']] = $j; }
    if (count($hit) !== 1) return $out + ['result' => count($hit) . ' jobs have this number']; $jid = (string)array_key_first($hit); $j = $hit[$jid]; $pid = (string)($j['project_id'] ?? '');
    $del = [['jobs', $jid, $j]]; $put = []; $work = []; $gone = []; $src = []; foreach ((array)($j['items'] ?? []) as $x) if (($x['src'] ?? '') !== '') $src[(string)$x['src']] = 1;
    foreach (['job_assign', 'qc', 'installations'] as $c) foreach ($all($c, '"' . $jid . '"') as $id => $b) if (($b['job_id'] ?? '') === $jid) { $del[] = [$c, $id, $b]; if ($c !== 'qc') $work[$c . ':' . $id] = 1; }
    foreach (['dispatches', 'sales_returns'] as $c) foreach ($all($c, '"' . $jid . '"') as $id => $b) {
        $keep = array_values(array_filter((array)($b['items'] ?? []), fn($x) => ($x['job_id'] ?? '') !== $jid)); if (count($keep) === count((array)($b['items'] ?? []))) continue;
        if ($keep) $put[] = [$c, $id, $b, array_merge($b, ['items' => $keep])]; else { $del[] = [$c, $id, $b]; $gone[$c][$id] = 1; if ($c === 'dispatches') $work['dispatches:' . $id] = 1; }
    }
    // a return of a challan that goes, and the part of the bill that was taken off for these goods
    foreach ($gone['sales_returns'] ?? [] as $id => $_) foreach ($all('bill_waivers', '"' . $id . '"') as $w => $b) if (($b['ref_id'] ?? '') === $id) $del[] = ['bill_waivers', $w, $b];
    // ---- what holds it
    $why = ''; $own = array_filter(array_keys($src), 'djOwn');
    if ($src) { foreach (['proformas' => 'Proforma ', 'credit_notes' => 'Credit note '] as $c => $w) foreach ($all($c, '"' . $pid . '"') as $b) if (($b['status'] ?? '') !== 'Canceled') foreach ((array)($b['lines'] ?? []) as $l) if (isset($src[(string)($l['src'] ?? '')])) $why = $w . ($b['no'] ?? '') . ' has items of this job. Cancel it first.'; }
    foreach (query("SELECT body FROM umang_documents WHERE collection_path='work_orders'")->fetchAll(PDO::FETCH_COLUMN) as $raw) { $b = json_decode($raw, true); if (!in_array($b['status'] ?? '', ['Cancelled', 'Canceled'], true)) foreach ((array)($b['lines'] ?? []) as $l) if (isset($work[($l['kind'] ?? '') . ':' . ($l['source_id'] ?? '')]) && (float)($l['quantity'] ?? 0) > 0) $why = 'Work Order ' . ($b['no'] ?? '') . ' has work of this job. Cancel or revise it first.'; }
    foreach ($gone['sales_returns'] ?? [] as $id => $_) foreach ($all('jobs', '"' . $id . '"') as $x => $b) if ($x !== $jid && ($b['rework']['return_id'] ?? '') === $id && ($b['status'] ?? '') !== 'Canceled') $why = 'Free rework Job ' . ($b['no'] ?? '') . ' was made from it.';
    if ($why !== '') { $j['edits'] = array_merge((array)($j['edits'] ?? []), [['at' => gmdate('Y-m-d\TH:i:s\Z'), 'by' => '', 'what' => ['This job could not be deleted. ' . $why]]]); vfPut('jobs', $jid, $j); return $out + ['result' => $why]; }
    if ($own && ($r = document('project_rates', $pid)) && ($left = array_diff_key((array)($r['rates'] ?? []), array_flip(array_filter($own, 'djTyped')))) != (array)($r['rates'] ?? [])) $put[] = ['project_rates', $pid, $r, array_merge($r, ['rates' => (object)$left])];
    $refs = []; foreach ($del as [$c, $id]) $refs[$c . '/' . $id] = 1; foreach (['message_queue', 'message_log'] as $c) foreach (query('SELECT id,body FROM umang_documents WHERE collection_path=?', [$c])->fetchAll(PDO::FETCH_ASSOC) as $r) { $b = json_decode($r['body'], true) ?: []; if (isset($refs[(string)($b['ref'] ?? '')])) $del[] = [$c, (string)$r['id'], $b]; }
    // ---- the backup first, then the change
    $file = $dir . '/umang-job-delete-backup-' . gmdate('Ymd-His') . '.json'; $txt = ''; foreach (array_merge($del, $put) as $x) $txt .= json_encode(['path' => $x[0], 'id' => $x[1], 'body' => $x[2]], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
    if (file_put_contents($file, $txt) !== strlen($txt) || file_get_contents($file) !== $txt) throw new RuntimeException('The backup could not be saved, so nothing was deleted.'); @chmod($file, 0600);
    $n = []; foreach ($del as [$c, $id]) { query('DELETE FROM umang_documents WHERE collection_path=? AND id=?', [$c, $id]); $n[$c] = ($n[$c] ?? 0) + 1; } foreach ($put as [$c, $id, , $b]) vfPut($c, $id, $b);
    return $out + ['result' => 'deleted', 'backup' => basename($file), 'deleted' => $n, 'changed' => count($put)];
}
