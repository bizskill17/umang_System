<?php
/* Starts the work of one project again, found by its number, for all its jobs that are not canceled: its delivery challans (with their installations and returns), its quality checks and the assignments
   of Printing, Laser, Fabrication and Cutting (and of Assembly, a step of before) are taken away. Project, sheet, quotation, designs, rates and the jobs themselves stay, also the installation persons chosen in them,
   so every item waits in the Assign views again with its full quantity. A canceled job keeps what it has; a challan it shares keeps its items.
   Nothing is taken away when any of it is billed, credited, on a Work Order that is not canceled, or has a free rework job: the reason is then written in the jobs (View > Changes).
   The numbers of the challans are not given again. Uploaded files stay, so that the backup can be put back whole. */
if (!defined('UMANG_VENDOR_FINANCE')) { http_response_code(404); exit; }
const RESET_STEPS = ['Printing', 'Laser', 'Fabrication', 'Cutting', 'Assembly'];
function projectResetOnce(string $no, string $dir): array {
    $out = ['at' => gmdate('c'), 'no' => $no]; $now = gmdate('Y-m-d\TH:i:s\Z');
    $rows = function (string $path): array { $o = []; foreach (query('SELECT id,body FROM umang_documents WHERE collection_path=? ORDER BY id', [$path])->fetchAll(PDO::FETCH_ASSOC) as $r) $o[(string)$r['id']] = json_decode($r['body'], true) ?: []; return $o; };
    $hit = array_filter($rows('projects'), fn($p) => trim((string)($p['no'] ?? '')) === $no); if (count($hit) !== 1) return $out + ['result' => count($hit) . ' projects have this number'];
    $pid = (string)array_key_first($hit); $p = $hit[$pid]; $jobs = array_filter($rows('jobs'), fn($j) => ($j['project_id'] ?? '') === $pid && ($j['status'] ?? '') !== 'Canceled');
    if (!$jobs) return $out + ['result' => 'the project has no job'];
    $src = []; foreach ($jobs as $j) foreach ((array)($j['items'] ?? []) as $x) if (($x['src'] ?? '') !== '') $src[(string)$x['src']] = 1;
    $of = fn(array $x): bool => isset($jobs[(string)($x['job_id'] ?? '')]); $del = []; $put = []; $work = []; $ret = []; $said = []; $busy = [];
    // ---- what goes
    foreach (['job_assign', 'qc', 'installations'] as $c) foreach ($rows($c) as $id => $b) if ($of($b)) {
        $j = (string)$b['job_id']; if ($c === 'job_assign' && !in_array($b['stage'] ?? '', RESET_STEPS, true)) { $busy[$j] = 1; continue; } // a step of his own, which he did not name, stays
        $del[] = [$c, $id, $b]; if ($c !== 'qc') $work[$c . ':' . $id] = 1; $k = $c === 'job_assign' ? $b['stage'] : $c; $said[$j][$k] = ($said[$j][$k] ?? 0) + 1;
    }
    foreach (['dispatches', 'sales_returns'] as $c) foreach ($rows($c) as $id => $b) {
        $l = (array)($b['items'] ?? []); $mine = array_filter($l, $of); if (!$mine) continue; $keep = array_values(array_filter($l, fn($x) => !$of($x)));
        if ($keep) $put[] = [$c, $id, $b, array_merge($b, ['items' => $keep])]; else { $del[] = [$c, $id, $b]; if ($c === 'dispatches') $work['dispatches:' . $id] = 1; }
        if ($c === 'sales_returns') $ret[$id] = !$keep; foreach ($mine as $x) $said[(string)$x['job_id']][$c][(string)($b['no'] ?? '')] = 1;
    }
    foreach ($rows('bill_waivers') as $id => $b) if (isset($ret[(string)($b['ref_id'] ?? '')]) && ($ret[$b['ref_id']] || isset($src[(string)($b['src'] ?? '')]))) $del[] = ['bill_waivers', $id, $b]; // what a return had taken off the bill
    if (!$del && !$put) return $out + ['result' => 'there is nothing to take away'];
    // ---- what holds it
    $why = ($p['status'] ?? '') === 'Canceled' || !empty($p['order_canceled']) ? 'The order of this project is canceled.' : '';
    foreach (['proformas' => 'Proforma ', 'credit_notes' => 'Credit note '] as $c => $w) foreach ($rows($c) as $b) if (($b['status'] ?? '') !== 'Canceled') foreach ((array)($b['lines'] ?? []) as $l) if (isset($src[(string)($l['src'] ?? '')])) $why = $w . ($b['no'] ?? '') . ' has items of this project. Cancel it first.';
    foreach ($rows('work_orders') as $b) if (!in_array($b['status'] ?? '', ['Cancelled', 'Canceled'], true)) foreach ((array)($b['lines'] ?? []) as $l) if (isset($work[($l['kind'] ?? '') . ':' . ($l['source_id'] ?? '')]) && (float)($l['quantity'] ?? 0) > 0) $why = 'Work Order ' . ($b['no'] ?? '') . ' has work of this project. Cancel or revise it first.';
    foreach ($rows('jobs') as $b) if (isset($ret[(string)($b['rework']['return_id'] ?? '')]) && ($b['status'] ?? '') !== 'Canceled') $why = 'Free rework Job ' . ($b['no'] ?? '') . ' was made from a return. Cancel it first.';
    $note = fn(array $j, string $t): array => array_merge($j, ['edits' => array_slice(array_merge((array)($j['edits'] ?? []), [['at' => $now, 'by' => '', 'what' => [$t]]]), -200)]);
    if ($why !== '') { foreach ($jobs as $id => $j) vfPut('jobs', (string)$id, $note($j, 'Dispatch, quality check and assignments could not be removed. ' . $why)); return $out + ['result' => $why]; }
    // ---- the jobs wait for their work again, each one says what was taken away; a completed project is open again
    foreach ($jobs as $id => $j) {
        $s = $said[$id] ?? []; if (!$s) continue; $t = []; $many = fn(int $n, string $w): string => $n . ' ' . $w . ($n > 1 ? 's' : '');
        if (!empty($s['dispatches'])) $t[] = 'delivery ' . implode(', ', array_keys($s['dispatches'])); if (!empty($s['installations'])) $t[] = $many($s['installations'], 'installation'); if (!empty($s['sales_returns'])) $t[] = 'return ' . implode(', ', array_keys($s['sales_returns']));
        if (!empty($s['qc'])) $t[] = $many($s['qc'], 'quality check'); foreach (RESET_STEPS as $k) if (!empty($s[$k])) $t[] = $many($s[$k], $k . ' assignment');
        $put[] = ['jobs', (string)$id, $j, $note(array_merge($j, ['status' => isset($busy[$id]) ? 'In Progress' : 'Pending', 'updatedAt' => $now]), 'Removed, to assign the work again: ' . implode('; ', $t) . '.')];
    }
    if (($p['status'] ?? '') === 'Completed') $put[] = ['projects', $pid, $p, array_merge($p, ['status' => 'In Progress', 'updatedAt' => $now, 'reopened' => array_merge((array)($p['reopened'] ?? []), [['at' => $now, 'by' => '', 'reason' => 'The work is assigned again', 'completion' => $p['completion'] ?? null]])])];
    // a WhatsApp message about it that is not sent yet is not sent any more; the list of sent messages stays
    $refs = []; foreach ($del as [$c, $id]) $refs[$c . '/' . $id] = 1; $wait = $rows('message_queue');
    foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='message_log' AND body LIKE '%\"queued\"%'")->fetchAll(PDO::FETCH_ASSOC) as $r) { $b = json_decode($r['body'], true) ?: []; if (($b['status'] ?? '') !== 'queued' || !isset($refs[(string)($b['ref'] ?? '')])) continue; $del[] = ['message_log', (string)$r['id'], $b]; if (isset($wait[(string)$r['id']])) $del[] = ['message_queue', (string)$r['id'], $wait[(string)$r['id']]]; }
    // ---- the backup first, then the change
    $file = $dir . '/umang-project-reset-backup-' . gmdate('Ymd-His') . '.json'; $txt = ''; foreach (array_merge($del, $put) as $x) $txt .= json_encode(['path' => $x[0], 'id' => (string)$x[1], 'body' => $x[2]], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
    if (file_put_contents($file, $txt) !== strlen($txt) || file_get_contents($file) !== $txt) throw new RuntimeException('The backup could not be saved, so nothing was taken away.'); @chmod($file, 0600);
    $n = []; foreach ($del as [$c, $id]) { query('DELETE FROM umang_documents WHERE collection_path=? AND id=?', [$c, $id]); $n[$c] = ($n[$c] ?? 0) + 1; } foreach ($put as [$c, $id, , $b]) vfPut($c, $id, $b);
    return $out + ['result' => 'done', 'backup' => basename($file), 'deleted' => $n, 'changed' => count($put)];
}
