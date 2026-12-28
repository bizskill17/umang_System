<?php
/* Deletes one Work Order completely, found by its number: the order, its revisions, its lines in the Vendor Ledger, and links to payments that were taken back before.
   The tasks that were on it stay with their vendor and wait in Pending Work Orders again by themselves. When it was the last one made, the next Work Order gets its number again.
   Nothing is deleted while a payment, the vendor's invoice or material is recorded on it. Uploaded files stay, so that the backup can be put back whole. */
if (!defined('UMANG_VENDOR_FINANCE')) { http_response_code(404); exit; }
function woDeleteOnce(string $no, string $dir): array {
    $out = ['at' => gmdate('c'), 'no' => $no]; $hit = array_values(array_filter(vfRows('work_orders'), fn($w) => trim((string)($w['no'] ?? '')) === $no && empty($w['opening']))); // an old bill of Opening Balances is no Work Order
    if (count($hit) !== 1) return $out + ['result' => count($hit) . ' Work Orders have this number'];
    $lock = function (string $k): void { query('INSERT IGNORE INTO umang_leases(lease_key,holder,expires_at) VALUES(?,?,0)', [$k, '']); query('SELECT holder FROM umang_leases WHERE lease_key=? FOR UPDATE', [$k])->fetchColumn(); };
    $id = (string)$hit[0]['id']; $lock('vendor-finance:' . ($hit[0]['vendor_id'] ?? '')); // as every other action on Work Orders and payments of this vendor
    $w = document('work_orders', $id, true); $del = [['work_orders', $id, $w]]; $put = []; $why = ''; $mine = fn(array $x) => ($x['work_order_id'] ?? '') === $id;
    // ---- what holds it
    if (trim((string)($w['bill_reference'] ?? '')) !== '') $why = 'The vendor invoice ' . $w['bill_reference'] . ' is recorded on it.';
    foreach (vfRows('vendor_allocations') as $x) if ($mine($x)) { if (($x['status'] ?? '') === 'Active') $why = 'A payment is recorded on it.'; else $del[] = ['vendor_allocations', $x['id'], $x]; }
    foreach (vfRows('vendor_payments') as $x) if ($mine($x) && ($x['status'] ?? '') === 'Active') $why = 'Material ' . ($x['no'] ?? '') . ' is issued on it.';
    foreach (vfRows('vendor_materials') as $x) if ($mine($x) && ($x['status'] ?? '') !== 'Canceled') $why = 'Material ' . ($x['no'] ?? '') . ' is given on it.';
    if ($why !== '') return $out + ['result' => 'not deleted: ' . $why];
    foreach (vfRows('work_order_versions') as $x) if ($mine($x)) $del[] = ['work_order_versions', $x['id'], $x];
    foreach (vfRows('finance_events') as $x) if (($x['record_id'] ?? '') === $id || ($x['result']['id'] ?? '') === $id) $del[] = ['finance_events', $x['id'], $x];
    $seq = (int)($w['seq'] ?? 0); if ($seq > 0 && preg_match('/^WO-(\d\d)\/\d\d-/', $no, $m)) { // the last one made: its number is free again
        $k = 'work-order-20' . $m[1]; $lock($k); $c = document('counters', $k, true); if ((int)($c['next'] ?? 0) === $seq + 1) $put[] = ['counters', $k, $c, ['next' => $seq] + $c];
    }
    // ---- the backup first, then the change
    $body = fn(array $b) => array_diff_key($b, ['id' => 1]); $file = $dir . '/umang-work-order-delete-backup-' . gmdate('Ymd-His') . '.json'; $txt = '';
    foreach (array_merge($del, $put) as $x) $txt .= json_encode(['path' => $x[0], 'id' => $x[1], 'body' => $body($x[2])], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
    if (file_put_contents($file, $txt) !== strlen($txt) || file_get_contents($file) !== $txt) throw new RuntimeException('The backup could not be saved, so nothing was deleted.'); @chmod($file, 0600);
    $n = []; foreach ($del as [$c, $i]) { query('DELETE FROM umang_documents WHERE collection_path=? AND id=?', [$c, $i]); $n[$c] = ($n[$c] ?? 0) + 1; } foreach ($put as [$c, $i, , $b]) vfPut($c, $i, $b);
    return $out + ['result' => 'deleted', 'backup' => basename($file), 'deleted' => $n, 'number_free' => (bool)$put];
}
