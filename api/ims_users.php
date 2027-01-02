<?php
/* A user of this app is a user in the Inventory system (IMS) too, by itself (owner, 02/01/2027: "Show all user Name", "Add this app user also in IMS").
   It takes only its own users for Requested By and Entered By of a requisition. Who is there already, by the name or the e-mail, is taken as he is and never changed.
   A new one has no menu there and a password nobody knows, so he can't sign in there until the store gives him a password and menus. Nothing is ever changed or deleted there.
   It runs with the projects: after the reply of a request, and again every few minutes (ims_projects.php). The link is kept in _ims_users/<user id>, never in the user himself. */
if (!defined('UMANG_VENDOR_FINANCE')) exit;
const IMSU = '_ims_users';
const IMSU_ROLE = 'Umang System User';
function imsUserName(string $n): string { return mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $n))); }
function imsUserPut(string $id, array $l): void { query('INSERT INTO umang_documents(collection_path,id,body) VALUES(?,?,?) ON DUPLICATE KEY UPDATE body=VALUES(body)', [IMSU, $id, json_encode($l + ['at' => gmdate('c')], JSON_UNESCAPED_UNICODE)]); }
/* The user there for one of ours: the one linked before, else the same name or e-mail, else a new one. $rows is its list, also the inactive ones. */
function imsUserFor(string $id, array $u, array &$rows, bool &$made): array {
    $was = (string)((document(IMSU, $id) ?? [])['ims_id'] ?? ''); $n = imsUserName((string)($u['name'] ?? '')); $mail = mb_strtolower(trim((string)($u['email'] ?? ''))); $row = null;
    foreach ([fn($x) => $was !== '' && (string)$x['id'] === $was, fn($x) => imsUserName((string)($x['name'] ?? '')) === $n, fn($x) => $mail !== '' && in_array($mail, [mb_strtolower(trim((string)($x['email'] ?? ''))), mb_strtolower(trim((string)($x['loginId'] ?? '')))], true)] as $is)
        foreach ($rows as $x) if (!$row && $is($x)) $row = $x;
    if (!$row) {
        $name = trim((string)preg_replace('/\s+/u', ' ', (string)$u['name']));
        $r = imsCall('POST', '/api/masters/users', ['name' => mb_substr($name, 0, 190), 'email' => $mail, 'loginId' => $mail, 'role' => IMSU_ROLE, 'menuAccess' => [], 'isActive' => true, 'poApprovalAmount' => null, 'password' => bin2hex(random_bytes(20)), 'createdBy' => 'Umang System']);
        $row = (array)($r['user'] ?? []); $made = true;
        if (empty($row['id'])) { $rows = imsList('/api/masters/users?includeInactive=1', 'users'); foreach ($rows as $x) if (imsUserName((string)($x['name'] ?? '')) === $n) $row = $x; } else $rows[] = $row + ['name' => $name];
        if (empty($row['id'])) throw new RuntimeException('Inventory system: ' . $name . ' was not added.');
    }
    if ((string)$row['id'] !== $was) { imsUserPut($id, ['ims_id' => (string)$row['id'], 'name' => (string)$u['name']] + ($made ? ['made' => true] : [])); if (!$made && imsUserName((string)($row['name'] ?? '')) !== $n) imsUsersStale(); } // another spelling there: the form must know that it is the same person
    return $row;
}
/* Our user => his id there, for the form: one person stands in its lists once, also when the names are not spelled alike. */
function imsUserLinks(): array { $o = []; foreach (query('SELECT id,body FROM umang_documents WHERE collection_path=?', [IMSU])->fetchAll(PDO::FETCH_ASSOC) as $r) { $x = (string)((json_decode((string)$r['body'], true) ?: [])['ims_id'] ?? ''); if ($x !== '') $o[(string)$r['id']] = $x; } return $o; }
/* One at a time, so that nobody is added twice. */
function imsUsersLocked(callable $do) { $h = @fopen(dirname(__DIR__, 2) . '/config/umang-ims-users.lock', 'c'); if ($h) flock($h, LOCK_EX); try { return $do(); } finally { if ($h) { flock($h, LOCK_UN); fclose($h); } } }
function imsUsersStale(): void { $f = dirname(__DIR__, 2) . '/config/umang-ims-masters.json'; if (is_file($f)) @touch($f, min((int)filemtime($f), time() - 3601)); } // the form reads the new list
/* All active users of this app who are not linked yet. One that is refused is tried again after an hour; the others go on. Returns how many were added. */
function imsUsersSync(): int {
    global $imsBase, $config, $IMS_SOFT; $links = []; $do = [];
    foreach (query('SELECT id,body FROM umang_documents WHERE collection_path=?', [IMSU])->fetchAll(PDO::FETCH_ASSOC) as $r) $links[$r['id']] = json_decode((string)$r['body'], true) ?: [];
    foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='masters/users/rows'")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $u = json_decode((string)$r['body'], true) ?: []; $l = $links[$r['id']] ?? []; if (!empty($l['ims_id']) || ($u['status'] ?? '') === 'Inactive' || trim((string)($u['name'] ?? '')) === '' || (!empty($l['err']) && strtotime((string)$l['at']) > time() - 3600)) continue; $do[(string)$r['id']] = $u;
    }
    if (!$do) return 0;
    $imsBase = rtrim((string)($config['ims_url'] ?? 'https://ims.umangcommunications.com'), '/'); $IMS_SOFT = true;
    return imsUsersLocked(function () use ($do) {
        $rows = imsList('/api/masters/users?includeInactive=1', 'users'); $n = 0; if (!$rows) return 0; // an empty answer is not believed: everybody would be added once more
        foreach ($do as $id => $u) { $made = false;
            try { imsUserFor($id, $u, $rows, $made); if ($made) $n++; }
            catch (Throwable $e) { if (!str_starts_with($e->getMessage(), 'Inventory system: ')) throw $e; imsUserPut($id, ['err' => mb_substr($e->getMessage(), 0, 200)]); error_log('Umang IMS users: ' . mb_substr($e->getMessage(), 0, 160)); }
        }
        if ($n) imsUsersStale(); return $n;
    });
}
/* For a requisition that is sent now: the id there, added at this moment if need be. Throws with the reason. */
function imsUserId(string $id): string {
    $u = preg_match('/^[a-zA-Z0-9_-]{1,96}$/', $id) ? document('masters/users/rows', $id) : null; if (!$u) throw new RuntimeException('This user is not in Users any more. Raise the requisition again.');
    return imsUsersLocked(function () use ($id, $u) {
        $rows = imsList('/api/masters/users?includeInactive=1', 'users'); if (!$rows) throw new RuntimeException('The Inventory system sent no users.'); $made = false; $x = imsUserFor($id, $u, $rows, $made); if ($made) imsUsersStale();
        if (($x['isActive'] ?? true) === false || ($x['isActive'] ?? 1) === 0) throw new RuntimeException($u['name'] . ' is inactive in the Inventory system. Make the user active there.');
        return (string)$x['id'];
    });
}
