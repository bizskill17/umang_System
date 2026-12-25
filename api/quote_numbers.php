<?php
/* Quotation numbers: ONE serial for all firms in a financial year, only the short name of the firm in front differs
   (UC-26/27-3224, UC2-26/27-3225; owner, 25/12/2026). 26/27 begins at 3224; every later year begins at 1. */
const QUOTE_START = ['fy' => '26-27', 'from' => 3224, 'first' => 'UC-26/27-0001'];
const QUOTE_NO = '~^(.+)-(\d\d)/(\d\d)-(\d{4,})$~';
function quotePrefix(string $firm): string { $s = strtoupper(trim((string)((document('masters/firm/rows', $firm) ?? [])['short_name'] ?? ''))); return $s === '' ? 'Q' : $s; }
/* A quotation gets its number in the save that prepares it (need_no). A page opened before this change still sends a number it made itself: that one is not used.
   A number once given stays. If the firm is changed, only the short name in front changes. */
function quoteNumber(array &$b, ?array $old): void {
    $ask = !empty($b['need_no']); unset($b['need_no']); $was = (string)($old['no'] ?? '');
    if ($was !== '') {
        foreach (['no', 'seq', 'fy'] as $k) if (isset($old[$k])) $b[$k] = $old[$k]; else unset($b[$k]);
        if (($b['firm_id'] ?? '') !== ($old['firm_id'] ?? '') && preg_match(QUOTE_NO, $was, $m)) $b['no'] = quotePrefix((string)($b['firm_id'] ?? '')) . '-' . $m[2] . '/' . $m[3] . '-' . $m[4];
        return;
    }
    if (!$ask && !preg_match(QUOTE_NO, (string)($b['no'] ?? ''))) return;
    if (!document('_migrations', 'quote-serial-v1')) businessError('The quotation numbers are not ready yet. Try again, or tell the administrator.');
    unset($b['no'], $b['seq'], $b['fy']);
    yearNumber($b, 'quotations', 'quote', 'Quotation number', fn($fy, $n) => quotePrefix((string)($b['firm_id'] ?? '')) . '-' . $fy . '-' . str_pad((string)$n, 4, '0', STR_PAD_LEFT));
}
/* Once only: the quotations made before get their place in the one serial. UC-26/27-0001 is 3224; the others follow in the order they were made.
   Inside one firm the old order always stays. Only the number changes; the backup holds every record as it was. */
function quoteSerialOnce(string $dir): array {
    $all = fn($p) => array_map(fn($r) => ['id' => (string)$r['id'], 'b' => json_decode($r['body'], true) ?: []], query('SELECT id,body FROM umang_documents WHERE collection_path=? ORDER BY id', [$p])->fetchAll(PDO::FETCH_ASSOC));
    $made = fn($b) => (string)(($b['history'][0]['at'] ?? '') ?: ($b['prepared_at'] ?? '') ?: ($b['rec_at'] ?? '') ?: ($b['createdAt'] ?? '')); $lines = []; $first = null;
    foreach ($all('quotations') as $q) {
        if (!preg_match(QUOTE_NO, (string)($q['b']['no'] ?? ''), $m) || $m[2] . '-' . $m[3] !== QUOTE_START['fy']) continue;
        $q += ['m' => $m, 'at' => $made($q['b'])]; if ($q['b']['no'] === QUOTE_START['first'] && !$first) $first = $q; else $lines[$m[1]][] = $q;
    }
    foreach ($lines as &$l) usort($l, fn($x, $y) => [(int)$x['m'][4], $x['at'], $x['id']] <=> [(int)$y['m'][4], $y['at'], $y['id']]); unset($l);
    $order = $first ? [$first] : [];
    while ($lines = array_filter($lines)) { $k = null; foreach ($lines as $f => $l) if ($k === null || $l[0]['at'] < $lines[$k][0]['at']) $k = $f; $order[] = array_shift($lines[$k]); }
    $n = QUOTE_START['from']; $new = $text = $save = $put = [];
    foreach ($order as $q) {
        $no = $q['m'][1] . '-' . $q['m'][2] . '/' . $q['m'][3] . '-' . str_pad((string)$n, 4, '0', STR_PAD_LEFT);
        $new[$q['id']] = $no; $text[$q['b']['no']] = $no; $save[] = ['quotations', $q['id'], $q['b']]; $put[] = ['quotations', $q['id'], array_merge($q['b'], ['no' => $no, 'seq' => $n++, 'fy' => QUOTE_START['fy']])];
    }
    foreach ($new ? $all('proformas') : [] as $p) { // a proforma keeps the quotation number on each line
        $b = $p['b']; foreach ((array)($b['lines'] ?? []) as $i => $l) if (!empty($l['qno'])) $b['lines'][$i]['qno'] = $new[explode(':', (string)($l['src'] ?? ''))[0]] ?? $text[$l['qno']] ?? $l['qno'];
        if ($b != $p['b']) { $save[] = ['proformas', $p['id'], $p['b']]; $put[] = ['proformas', $p['id'], $b]; }
    }
    $file = '';
    if ($save) {
        $file = $dir . '/umang-quote-numbers-backup-' . gmdate('Ymd-His') . '.json'; $txt = '';
        foreach ($save as [$p, $id, $b]) $txt .= json_encode(['path' => $p, 'id' => $id, 'body' => $b], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
        if (file_put_contents($file, $txt) !== strlen($txt) || file_get_contents($file) !== $txt) throw new RuntimeException('The backup could not be saved, so no number was changed.');
        @chmod($file, 0600);
    }
    foreach ($put as [$p, $id, $b]) query('UPDATE umang_documents SET body=? WHERE collection_path=? AND id=?', [json_encode($b, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $p, $id]);
    query('INSERT INTO umang_documents(collection_path,id,body) VALUES(?,?,?) ON DUPLICATE KEY UPDATE body=VALUES(body)', ['counters', 'quote-' . QUOTE_START['fy'], json_encode(['next' => $n])]);
    return ['at' => gmdate('c'), 'backup' => basename($file), 'numbers' => $text];
}
