<?php
/* Deletes designs that were given before designs were kept in rows, found by their numbers: they have no item name and stand in no job. Their entries of work and approval and their messages go too, and their number in the lead's follow-ups.
   The project, its sheet, quotation, jobs, challans and bills stay. Uploaded files stay, so that the backup can be put back whole.
   A design stays when it has an item name now, or when anything else in the data names it (a job, a Work Order, money): each design is looked at by itself, and the reason is kept in the result. */
if (!defined('UMANG_VENDOR_FINANCE')) { http_response_code(404); exit; }
function designDeleteOnce(array $nos, string $dir): array {
    $out = ['at' => gmdate('c'), 'designs' => []]; $del = []; $put = []; $all = [];
    foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='designs' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $r) $all[(string)$r['id']] = json_decode($r['body'], true) ?: [];
    foreach ($nos as $no) {
        $hit = array_filter($all, fn($d) => trim((string)($d['no'] ?? '')) === $no); if (count($hit) !== 1) { $out['designs'][$no] = count($hit) . ' designs have this number'; continue; }
        $did = (string)array_key_first($hit); $d = $hit[$did]; if (!empty($d['item_id']) || trim((string)($d['item'] ?? '')) !== '' || !empty($d['lines'])) { $out['designs'][$no] = 'it has an item name'; continue; }
        $mine = [['designs', $did, $d]]; $ids = [$did => 1]; $refs = ['designs/' . $did => 1];
        foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='design_updates' AND body LIKE ?", ['%' . $did . '%'])->fetchAll(PDO::FETCH_ASSOC) as $r) { $b = json_decode($r['body'], true) ?: []; if (($b['design_id'] ?? '') === $did) { $mine[] = ['design_updates', (string)$r['id'], $b]; $ids[(string)$r['id']] = 1; $refs['design_updates/' . $r['id']] = 1; } }
        foreach (['message_queue', 'message_log'] as $c) foreach (query('SELECT id,body FROM umang_documents WHERE collection_path=?', [$c])->fetchAll(PDO::FETCH_ASSOC) as $r) { $b = json_decode($r['body'], true) ?: []; if (isset($refs[(string)($b['ref'] ?? '')])) $mine[] = [$c, (string)$r['id'], $b]; }
        // whatever else names the design or one of its entries keeps it
        $known = []; foreach ($mine as [$c, $id]) $known[$c . '/' . $id] = 1; $why = '';
        foreach (array_keys($ids) as $x) foreach (query('SELECT collection_path,id,body FROM umang_documents WHERE body LIKE ?', ['%' . $x . '%'])->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $c = (string)$r['collection_path']; if ($c[0] === '_' || isset($known[$c . '/' . $r['id']]) || in_array($c, ['message_queue', 'message_log'], true)) continue;
            $b = json_decode($r['body'], true) ?: []; $why = $c . ' ' . ($b['no'] ?? $r['id']) . ' has it';
        }
        if ($why !== '') { $out['designs'][$no] = $why; continue; }
        if (!empty($d['lead_id'])) foreach (query('SELECT id,body FROM umang_documents WHERE collection_path=?', ['leads/' . $d['lead_id'] . '/followups'])->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $k = 'leads/' . $d['lead_id'] . '/followups|' . $r['id']; $b = $put[$k][3] ?? (json_decode($r['body'], true) ?: []); if (!in_array($no, (array)($b['work_nos'] ?? []), true)) continue;
            $new = $b; $new['work_nos'] = array_values(array_filter((array)$b['work_nos'], fn($x) => $x !== $no)); if (!$new['work_nos']) unset($new['work_nos']);
            $put[$k] = ['leads/' . $d['lead_id'] . '/followups', (string)$r['id'], $put[$k][2] ?? $b, $new];
        }
        $del = array_merge($del, $mine); $out['designs'][$no] = 'deleted with ' . (count($mine) - 1) . ' entries';
    }
    if (!$del) return $out + ['result' => 'nothing deleted'];
    // ---- the backup first, then the change
    $file = $dir . '/umang-design-delete-backup-' . gmdate('Ymd-His') . '.json'; $txt = ''; foreach (array_merge($del, array_values($put)) as $x) $txt .= json_encode(['path' => $x[0], 'id' => $x[1], 'body' => $x[2]], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
    if (file_put_contents($file, $txt) !== strlen($txt) || file_get_contents($file) !== $txt) throw new RuntimeException('The backup could not be saved, so nothing was deleted.'); @chmod($file, 0600);
    foreach ($del as [$c, $id]) query('DELETE FROM umang_documents WHERE collection_path=? AND id=?', [$c, $id]); foreach ($put as [$c, $id, , $b]) vfPut($c, $id, $b);
    return $out + ['result' => 'deleted', 'backup' => basename($file)];
}
