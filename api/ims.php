<?php
/* Bridge to the Umang Inventory Management System (IMS): reads its masters for the
   Material Requisition form, sends requisitions to it and reads their status back. */
if (!defined('UMANG_VENDOR_FINANCE')) exit;
if ($action !== 'ims') return;
if (!$user) reject('Sign in first.', 401, 'unauthenticated');
$allowed = in_array((string)($input['cmd'] ?? ''), ['masters', 'status', 'project'], true) ? ($user['allowed_views'] ?? null) : writeRights();
if (empty($user['owner']) && is_array($allowed) && !array_filter($allowed, fn($v) => is_string($v) && (($input['cmd'] ?? '') === 'project' ? $v === 'projects.summary' : str_starts_with($v, 'requisition.')))) reject('You do not have access to Material Requisition.', 403);
$imsBase = rtrim((string)($config['ims_url'] ?? 'https://ims.umangcommunications.com'), '/');

$IMS_SOFT = false;
function imsFail(string $m, int $code, string $c): void { global $IMS_SOFT; if ($IMS_SOFT) throw new RuntimeException($m); reject($m, $code, $c); }
function imsCall(string $method, string $path, ?array $body = null): array {
    global $imsBase;
    $headers = ['Accept: application/json'];
    if ($body !== null) $headers[] = 'Content-Type: application/json';
    if (function_exists('curl_init')) {
        $ch = curl_init($imsBase . $path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers]);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
        $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch);
        if ($raw === false) imsFail('Cannot reach the Inventory system: ' . $err, 502, 'unavailable');
    } else {
        $ctx = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", $headers), 'content' => $body !== null ? json_encode($body, JSON_UNESCAPED_UNICODE) : '', 'timeout' => 40, 'ignore_errors' => true]]);
        $raw = @file_get_contents($imsBase . $path, false, $ctx);
        if ($raw === false) imsFail('Cannot reach the Inventory system.', 502, 'unavailable');
        $code = 200; foreach ($http_response_header ?? [] as $h) if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) $code = (int)$m[1];
    }
    $data = json_decode((string)$raw, true);
    if (!is_array($data)) imsFail('The Inventory system sent an unexpected reply.', 502, 'unavailable');
    if ($code >= 400 || isset($data['error'])) imsFail('Inventory system: ' . (string)($data['error'] ?? ('error ' . $code)), 502, 'ims_error');
    return $data;
}
function imsList(string $path, string $key): array { $d = imsCall('GET', $path); return is_array($d[$key] ?? null) ? $d[$key] : []; }
function pickFields(array $rows, array $keys): array { return array_map(fn($r) => array_intersect_key($r, array_flip($keys)), $rows); }

$cmd = (string)($input['cmd'] ?? '');
/* Several lists at once: the wait is that of the slowest one, not of all together. */
function imsLists(array $want): array {
    global $imsBase; $out = [];
    if (!function_exists('curl_multi_init')) { foreach ($want as $p => $k) $out[$k] = imsList('/api/masters/' . $p, $k); return $out; }
    $mh = curl_multi_init(); $hs = [];
    foreach ($want as $p => $k) { $h = curl_init($imsBase . '/api/masters/' . $p); curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_ENCODING => '', CURLOPT_HTTPHEADER => ['Accept: application/json']]); curl_multi_add_handle($mh, $h); $hs[$k] = $h; }
    do { $st = curl_multi_exec($mh, $run); if ($run && curl_multi_select($mh, 1.0) === -1) usleep(5000); } while ($run && $st === CURLM_OK);
    $bad = [];
    foreach ($hs as $k => $h) { $d = json_decode((string)curl_multi_getcontent($h), true); if ((int)curl_getinfo($h, CURLINFO_RESPONSE_CODE) !== 200 || !is_array($d) || isset($d['error'])) $bad[] = $k; else $out[$k] = is_array($d[$k] ?? null) ? $d[$k] : []; curl_multi_remove_handle($mh, $h); }
    curl_multi_close($mh);
    foreach ($bad as $k) $out[$k] = imsList('/api/masters/' . array_search($k, $want, true), $k); // one more try, with the reason if it fails
    return $out;
}
/* Kept for 1 hour (owner, 30/12/2026; before, 10 minutes); only the fields the form needs are kept (no contact or bank details). With $old an older copy (up to 30 days) is given at once, marked "stale":
   the form opens without waiting and asks for the new lists by itself (owner, 30/12/2026: "take too much time"). */
const IMS_KEEP = 3600;
const IMS_MASTERS = ['firms' => ['firms', 'id', 'name'], 'stores' => ['stores', 'id', 'name', 'firmId', 'location'], 'departments' => ['departments', 'id', 'name'], 'customers' => ['customers', 'id', 'name'], 'projects' => ['projects', 'id', 'name', 'clientName', 'firmId', 'status'], 'users' => ['users', 'id', 'name'],
    'suppliers' => ['suppliers', 'id', 'name', 'isVendor'], 'item-names' => ['itemNames', 'id', 'name', 'unitName', 'specificationIds'], 'specifications' => ['specifications', 'id', 'name'], 'items' => ['items', 'id', 'itemNameId', 'specificationsJson']];
function imsMasters(bool $fresh, bool $old = false): array {
    $cacheFile = dirname(__DIR__, 2) . '/config/umang-ims-masters.json';
    if (!$fresh && is_file($cacheFile)) { $age = time() - (int)filemtime($cacheFile); if ($age < IMS_KEEP || $old && $age < 30 * 86400) { $c = json_decode((string)file_get_contents($cacheFile), true); if (is_array($c)) return $age < IMS_KEEP ? $c : $c + ['stale' => true]; } }
    $got = imsLists(array_map(fn($m) => $m[0], IMS_MASTERS)); $out = [];
    $got['users'] = array_values(array_filter($got['users'], fn($u) => !isset($u['isActive']) || $u['isActive']));
    foreach (IMS_MASTERS as $m) $out[$m[0]] = pickFields($got[$m[0]], array_slice($m, 1));
    // Who stands there for a person the Inventory system does not know: its stock incharge, else an Admin of it.
    $out['stand'] = ''; foreach (['/stock|store/i', '/^admin$/i'] as $re) foreach ($got['users'] as $u) if ($out['stand'] === '' && preg_match($re, trim((string)($u['role'] ?? '')))) $out['stand'] = (string)$u['id'];
    $out['at'] = gmdate('c'); $tmp = $cacheFile . '.' . bin2hex(random_bytes(4));
    if (@file_put_contents($tmp, json_encode($out, JSON_UNESCAPED_UNICODE)) !== false && !@rename($tmp, $cacheFile)) @unlink($tmp);
    return $out;
}
/* Project Summary (owner, 28/12/2026): what the store issued for a project and what came back. The Inventory system sends all its transactions at once, so they are kept for 3 minutes. */
function imsMoves(): array {
    $f = dirname(__DIR__, 2) . '/config/umang-ims-moves.json';
    if (is_file($f) && filemtime($f) > time() - 180) { $c = json_decode((string)file_get_contents($f), true); if (is_array($c)) return $c; }
    $o = []; $s = fn($v) => trim((string)($v ?? ''));
    foreach (['issues' => 'issueType', 'returns' => 'returnType'] as $k => $type) { $o[$k] = []; foreach (imsList('/api/stock-transactions/' . $k, $k) as $t) if (($t[$type] ?? '') === 'Project')
        $o[$k][] = ['no' => $s($t['transactionNo'] ?? ''), 'date' => substr($s($t['date'] ?? ''), 0, 10), 'pid' => $s($t['projectId'] ?? ''), 'rid' => $s($t['materialRequestId'] ?? ''), 'req' => $s($t['materialRequestNo'] ?? ''), 'store' => $s($t['store'] ?? ''), 'to' => $s($t[$k === 'issues' ? 'issuedTo' : 'returnBy'] ?? ''), 'by' => $s($t['person'] ?? ''),
            'items' => array_map(fn($i) => [$s($i['itemId'] ?? ''), (float)($i['quantity'] ?? 0), $s($i['specification'] ?? ''), $s($i['item'] ?? '')], (array)($t['items'] ?? []))]; }
    @file_put_contents($f, json_encode($o, JSON_UNESCAPED_UNICODE), LOCK_EX); return $o;
}
if (in_array($cmd, ['masters', 'project', 'status'], true) && session_status() === PHP_SESSION_ACTIVE) session_write_close(); // these only read: other requests of the same person need not wait for the Inventory system
if ($cmd === 'masters') { $m = imsMasters(!empty($input['fresh']), true); if (($input['have'] ?? '') !== '' && $input['have'] === ($m['at'] ?? '')) $m = ['same' => true, 'at' => $m['at']] + (isset($m['stale']) ? ['stale' => true] : []); reply($m); } // the browser has these lists already
if ($cmd === 'project') {
    $id = (string)($input['id'] ?? ''); $p = preg_match('/^[a-zA-Z0-9_-]{1,96}$/', $id) ? (partUser() ? partFind('projects', $id) : document('projects', $id)) : null; $no = trim((string)($p['no'] ?? ''));
    if (!$p || $no === '') reject('Project not found.', 404);
    /* The project there must carry the number exactly as here ("26-27/39", more words may follow). The older projects of the Inventory system have numbers of the old app ("26/27 - 39 - (Signage Work ...)"), which are OTHER projects: never compare the bare numbers. */
    $M = imsMasters(false); $pids = []; foreach ((array)$M['projects'] as $x) if (imsHasNo((string)($x['name'] ?? ''), $no)) $pids[(string)$x['id']] = 1;
    $made = (string)((document(IMSP, $id) ?? [])['ims_id'] ?? ''); if ($made !== '') $pids[$made] = 1; // made there from here
    $reqs = []; foreach (query("SELECT body FROM umang_documents WHERE collection_path='material_requisitions' AND body LIKE ?", ['%"' . $id . '"%'])->fetchAll(PDO::FETCH_COLUMN) as $b) { $r = json_decode((string)$b, true) ?: []; if (($r['project_id'] ?? '') === $id && !empty($r['ims_id'])) $reqs[(string)$r['ims_id']] = 1; }
    $names = array_column((array)$M['itemNames'], null, 'id'); $items = array_column((array)$M['items'], null, 'id'); $out = ['known' => (bool)$pids, 'issues' => [], 'returns' => []];
    if ($pids || $reqs) foreach (imsMoves() as $k => $l) foreach ($l as $t) { if (!isset($pids[$t['pid']]) && !($k === 'issues' && $t['rid'] !== '' && isset($reqs[$t['rid']]))) continue;
        foreach ($t['items'] as [$iid, $q, $spec, $label]) { $n = $names[$items[$iid]['itemNameId'] ?? ''] ?? null;
            $out[$k][] = ['no' => $t['no'], 'date' => $t['date'], 'req' => $t['req'], 'store' => $t['store'], 'to' => $t['to'], 'by' => $t['by'], 'itemId' => $iid, 'item' => (string)($n['name'] ?? $label), 'desc' => implode(' · ', array_filter(array_map('trim', preg_split('/\r?\n/', $spec)), fn($z) => $z !== '')), 'unit' => (string)($n['unitName'] ?? ''), 'qty' => $q]; } }
    foreach (['issues', 'returns'] as $k) usort($out[$k], fn($a, $b) => [$a['date'], $a['no']] <=> [$b['date'], $b['no']]);
    reply($out);
}
function mrSave(string $id, array $doc): void { $doc['updatedAt'] = gmdate('Y-m-d\TH:i:s\Z'); query('UPDATE umang_documents SET body=? WHERE collection_path=? AND id=?', [json_encode($doc, JSON_UNESCAPED_UNICODE), 'material_requisitions', $id]); }
if ($cmd === 'send') {
    /* Sends one requisition saved in this app. The IMS gives the only number; this app stores it.
       A lock stops two sends of the same requisition, and a reference written into the IMS remarks
       lets a retry find a requisition the IMS already created instead of creating it twice. */
    if (isset($input['request'])) reject('This page is out of date. Press Ctrl+F5 to reload it, then submit again.', 409, 'stale_page');
    $id = (string)($input['id'] ?? '');
    if (!preg_match('/^[a-zA-Z0-9_-]{1,96}$/', $id)) reject('Invalid requisition.');
    txBegin();
    $doc = document('material_requisitions', $id, true);
    if (!$doc) { txRollback(); reject('Requisition not found.', 404); }
    if (!empty($doc['ims_id'])) { txCommit(); reply(['id' => $doc['ims_id'], 'requestNo' => $doc['no'] ?? '', 'already' => true]); }
    if (($doc['status'] ?? '') === 'Canceled') { txRollback(); reject('This requisition is canceled.'); }
    if (!empty($doc['sending_at']) && strtotime((string)$doc['sending_at']) > time() - 120) { txRollback(); reject('This requisition is already being sent. Wait a moment and refresh.', 409); }
    $tried = !empty($doc['send_attempts']);
    $doc['sending_at'] = gmdate('c'); $doc['send_attempts'] = (int)($doc['send_attempts'] ?? 0) + 1; mrSave($id, $doc);
    txCommit();
    $ref = 'Umang System ref ' . $id;
    $found = null;
    if ($tried) foreach (imsList('/api/material-requests', 'requests') as $r) if (str_contains((string)($r['remarks'] ?? ''), $ref)) { $found = ['id' => (string)$r['id'], 'requestNo' => (string)($r['request_no'] ?? $r['requestNo'] ?? '')]; break; }
    if (!$found) {
        $p = is_array($doc['ims_ref'] ?? null) ? $doc['ims_ref'] : [];
        $items = [];
        foreach ((array)($p['items'] ?? []) as $it) { $iid = trim((string)($it['itemId'] ?? '')); $q = (float)($it['quantity'] ?? 0); if ($iid !== '' && is_finite($q) && $q > 0) $items[] = ['itemId' => $iid, 'quantity' => $q, 'specification' => mb_substr(trim((string)($it['specification'] ?? '')), 0, 1000)]; }
        $type = ($p['requestByType'] ?? '') === 'Vendor' ? 'Vendor' : 'Inhouse';
        $s = fn($k) => ($v = trim((string)($p[$k] ?? ''))) === '' ? null : mb_substr($v, 0, 255);
        $remarks = trim((string)($p['remarks'] ?? '')); $who = ['requestByUserId' => $type === 'Inhouse' ? $s('requestByUserId') : null, 'enteredByUserId' => $s('enteredByUserId')];
        /* The Inventory system takes only its own users. A user of this app who has no account there (owner, 02/01/2027) is looked for by the name once more; if it does not know the name, its stock incharge stands there and the real name comes first in the remarks. */
        $miss = array_filter(['requestByUserId' => $type === 'Inhouse' && $who['requestByUserId'] === null ? $s('requestByName') : null, 'enteredByUserId' => $who['enteredByUserId'] === null ? $s('enteredByName') : null]);
        if ($miss) {
            $IMS_SOFT = true;
            try { $M = imsMasters(false); if (!isset($M['stand'])) $M = imsMasters(true); }
            catch (Throwable $e) { $d = document('material_requisitions', $id); if ($d) { unset($d['sending_at']); $d['send_error'] = $e->getMessage(); mrSave($id, $d); } reject($e->getMessage() . ' It is saved here; press Send again later. It will not be duplicated.', 502, 'ims_error'); }
            $IMS_SOFT = false; $ids = []; foreach ((array)$M['users'] as $u) $ids[mb_strtolower(trim((string)$u['name']))] = (string)$u['id']; $real = [];
            foreach ($miss as $k => $name) { $who[$k] = $ids[mb_strtolower($name)] ?? null; if ($who[$k] === null) { $who[$k] = $M['stand'] !== '' ? $M['stand'] : null; $real[] = ($k === 'requestByUserId' ? 'Requested by: ' : 'Entered by: ') . $name; } }
            if ($real) $remarks = implode("\n", $real) . ($remarks !== '' ? "\n" . $remarks : '');
        }
        $remarks = ($remarks !== '' ? $remarks . "\n" : '') . '[' . $ref . ']';
        $body = ['date' => $s('date'), 'firmId' => $s('firmId'), 'storeId' => $s('storeId'), 'department' => $s('department'), 'customerId' => $s('customerId'), 'projectId' => $s('projectId'), 'requestByType' => $type,
            'requestByUserId' => $who['requestByUserId'], 'requestBySupplierId' => $type === 'Vendor' ? $s('requestBySupplierId') : null, 'enteredByUserId' => $who['enteredByUserId'], 'remarks' => $remarks, 'items' => $items];
        $IMS_SOFT = true;
        try { $r = imsCall('POST', '/api/material-requests', $body); }
        catch (Throwable $e) { $d = document('material_requisitions', $id); if ($d) { unset($d['sending_at']); $d['send_error'] = $e->getMessage(); mrSave($id, $d); } reject($e->getMessage() . ' It is saved here; press Send again later. It will not be duplicated.', 502, 'ims_error'); }
        $IMS_SOFT = false;
        $found = ['id' => (string)($r['request']['id'] ?? ''), 'requestNo' => (string)($r['request']['requestNo'] ?? '')];
    }
    $d = document('material_requisitions', $id) ?? $doc;
    unset($d['sending_at'], $d['send_error']);
    if ($found['id'] === '') { $d['send_error'] = 'The Inventory system did not confirm it.'; mrSave($id, $d); reject('The Inventory system did not confirm the requisition. Press Send again; it will not be duplicated.', 502, 'ims_error'); }
    $d['ims_id'] = $found['id']; $d['no'] = $found['requestNo']; $d['status'] = 'Pending'; $d['sent_at'] = gmdate('c');
    mrSave($id, $d);
    reply($found);
}
if ($cmd === 'status') {
    // Status and issued quantities from the IMS; anything no longer pending there is closed.
    $ids = array_values(array_filter(array_map('strval', (array)($input['ids'] ?? []))));
    $pending = imsList('/api/material-requests/pending', 'requests'); $all = imsList('/api/material-requests', 'requests');
    $byId = [];
    foreach ($all as $r) $byId[(string)($r['id'] ?? '')] = ['status' => (string)($r['status'] ?? '')];
    foreach ($pending as $r) { $rid = (string)($r['id'] ?? ''); if (!isset($byId[$rid])) $byId[$rid] = ['status' => 'Pending']; $byId[$rid]['items'] = array_map(fn($i) => ['itemId' => (string)($i['item_id'] ?? $i['itemId'] ?? ''), 'issued' => (float)($i['issued_quantity'] ?? $i['issuedQuantity'] ?? 0)], (array)($r['items'] ?? [])); }
    $out = []; foreach ($ids as $rid) $out[$rid] = $byId[$rid] ?? ['status' => 'Not found'];
    reply(['status' => $out]);
}
reject('Unknown Inventory command.');
