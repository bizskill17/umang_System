<?php
/* A project made here is made in the Inventory system (IMS) too, by itself (owner, 28/12/2026: "Make it live").
   There the store issues and returns material against it, and Project Summary finds that material by the project.
   It runs after the reply of a request, so nobody waits, and again every few minutes: what could not be sent is sent then.
   What was sent is kept in _ims_projects/<project id>, never in the project itself. Nothing is ever deleted in the IMS, and its other projects are not touched. */
if (!defined('UMANG_VENDOR_FINANCE')) exit;
const IMSP = '_ims_projects';
/* Only the live site writes there. A copy of the app, or a test, does so only with its own ims_url in its config, so that no made-up project ever comes to the real IMS. */
function imsProjectsOn(): bool {
    global $config; if (($config['ims_projects'] ?? true) === false) return false;
    return !empty($config['ims_url']) || strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? ''))) === 'system.umangcommunications.com';
}
/* The project there belongs to this number only when its name begins with it exactly: "26-27/39", not "26-27/390", and not the "26/27 - 39" of the old app, which is another project. */
function imsHasNo(string $name, string $no): bool { return $no !== '' && (bool)preg_match('~^\s*' . preg_quote($no, '~') . '(?!\d)~u', $name); }
/* The firm there for a firm here: the same name; else JB, Unit 2 (UC2), or the main firm. */
function imsFirmId(array $firms, ?array $f): string {
    $k = fn($n) => trim((string)preg_replace('/[^a-z0-9]+/', ' ', str_replace(['private', 'limited'], ['pvt', 'ltd'], strtolower((string)$n)))); $n = $k($f['name'] ?? ''); $s = $k($f['short_name'] ?? '');
    foreach ($firms as $x) if ($n !== '' && $k($x['name'] ?? '') === $n) return (string)$x['id'];
    $want = preg_match('/^jb\b/', $n) || preg_match('/^jb/', $s) ? 'jb' : (str_contains($n, 'unit 2') || preg_match('/^uc ?2$/', $s) ? 'unit 2' : 'main');
    foreach ($firms as $x) { $y = $k($x['name'] ?? ''); if ($want === 'jb' ? preg_match('/^jb\b/', $y) : ($want === 'unit 2' ? str_contains($y, 'unit 2') : str_starts_with($y, 'umang') && !str_contains($y, 'unit 2'))) return (string)$x['id']; }
    return '';
}
function imsProjectPut(string $id, array $l): void { query('INSERT INTO umang_documents(collection_path,id,body) VALUES(?,?,?) ON DUPLICATE KEY UPDATE body=VALUES(body)', [IMSP, $id, json_encode($l, JSON_UNESCAPED_UNICODE)]); }
/* Sends what is new or changed. Returns how many were written there. */
function imsProjectsSync(int $limit = 60): int {
    global $imsBase, $config, $IMS_SOFT; $day = fn($d) => preg_match('/^\d{4}-\d\d-\d\d/', (string)$d, $m) ? $m[0] : null; $do = []; $links = [];
    foreach (query('SELECT id,body FROM umang_documents WHERE collection_path=?', [IMSP])->fetchAll(PDO::FETCH_ASSOC) as $r) $links[$r['id']] = json_decode((string)$r['body'], true) ?: [];
    foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='projects'")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $p = json_decode((string)$r['body'], true) ?: []; $id = (string)$r['id']; $no = trim((string)($p['no'] ?? '')); $st = (string)($p['status'] ?? ''); if ($no === '' || (!isset($links[$id]) && $st !== 'In Progress')) continue;
        $cust = trim((string)preg_replace('/\s+/u', ' ', (string)((document('masters/customers/rows', (string)($p['customer_id'] ?? '')) ?? [])['name'] ?? '')));
        $w = ['no' => $no, 'client' => $cust, 'start' => $day($p['date'] ?? ''), 'end' => $day($p['due'] ?? ''), 'status' => ['In Progress' => 'Active', 'Completed' => 'Complete'][$st] ?? 'Canceled', 'firm' => (string)($p['firm_id'] ?? '')];
        $sig = md5(json_encode($w)); if (($links[$id]['sig'] ?? '') !== $sig) $do[$id] = $w + ['sig' => $sig];
    }
    if (!$do) return 0;
    $imsBase = rtrim((string)($config['ims_url'] ?? 'https://ims.umangcommunications.com'), '/'); $IMS_SOFT = true; $done = 0;
    $firms = imsList('/api/masters/firms', 'firms'); $rows = imsList('/api/masters/projects', 'projects'); $byId = array_column($rows, null, 'id');
    foreach ($do as $id => $w) {
        if ($done >= $limit) break; $l = $links[$id] ?? []; $name = mb_substr($w['no'] . ($w['client'] !== '' ? ' - (' . $w['client'] . ')' : ''), 0, 190);
        $row = $byId[$l['ims_id'] ?? ''] ?? null; if (!$row) foreach ($rows as $x) if (imsHasNo((string)($x['name'] ?? ''), $w['no'])) { $row = $x; break; }
        if (!$row && $w['status'] !== 'Active') continue; // over, and not there any more
        // A name or a firm chosen by the store stays; only a name given from here follows the customer.
        if ($row && imsHasNo((string)$row['name'], $w['no']) && (string)$row['name'] !== ($l['name'] ?? '')) $name = (string)$row['name'];
        $firm = $row ? (string)($row['firmId'] ?? '') : imsFirmId($firms, document('masters/firm/rows', $w['firm'])); if ($firm === '') { error_log('Umang IMS projects: no firm'); continue; }
        $body = ['firmId' => $firm, 'name' => $name, 'clientName' => $w['client'], 'startDate' => $w['start'], 'endDate' => $w['end'], 'status' => $w['status']];
        $same = $row && (string)$row['name'] === $name && (string)($row['clientName'] ?? '') === $w['client'] && $day($row['startDate'] ?? '') === $w['start'] && $day($row['endDate'] ?? '') === $w['end'] && (string)($row['status'] ?? '') === $w['status'];
        if (!$same) { $r = $row ? imsCall('PUT', '/api/masters/projects/' . rawurlencode((string)$row['id']), $body) : imsCall('POST', '/api/masters/projects', $body); $done++; $row = ($r['project'] ?? []) + ($row ?? []); $rows[] = $row; }
        if (empty($row['id'])) continue; imsProjectPut($id, ['ims_id' => (string)$row['id'], 'name' => $name, 'sig' => $w['sig'], 'at' => gmdate('c')]);
    }
    if ($done) { $f = dirname(__DIR__, 2) . '/config/umang-ims-masters.json'; if (is_file($f)) @touch($f, min((int)filemtime($f), time() - 3601)); } // the forms and Project Summary read the new list
    return $done;
}
/* After the reply; one run at a time. An error (the IMS is down) changes nothing here: the next run sends it. */
function imsProjectsRun(): void {
    if (!imsProjectsOn()) return; $f = dirname(__DIR__, 2) . '/config/umang-ims-projects.tick'; $h = @fopen($f, 'c'); if (!$h || !flock($h, LOCK_EX | LOCK_NB)) return;
    @touch($f); @set_time_limit(180); if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request(); elseif (function_exists('litespeed_finish_request')) @litespeed_finish_request();
    try { imsProjectsSync(); } catch (Throwable $e) { error_log('Umang IMS projects: ' . mb_substr($e->getMessage(), 0, 160)); }
    if (($GLOBALS['config']['ims_users'] ?? true) !== false) try { imsUsersSync(); } catch (Throwable $e) { error_log('Umang IMS users: ' . mb_substr($e->getMessage(), 0, 160)); }
    flock($h, LOCK_UN);
}
$IMSP_ASKED = false;
function imsProjectsLater(): void { global $IMSP_ASKED; if ($IMSP_ASKED || !imsProjectsOn()) return; $IMSP_ASKED = true; register_shutdown_function('imsProjectsRun'); }
if ($user) { $imspTick = dirname(__DIR__, 2) . '/config/umang-ims-projects.tick'; clearstatcache(true, $imspTick); if (!is_file($imspTick) || filemtime($imspTick) < time() - 300) imsProjectsLater(); }
