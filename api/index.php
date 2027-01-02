<?php
/** Umang Hostinger API. Configuration and uploaded files live outside public_html. */
declare(strict_types=1);
// Maintenance switch: the deploy writes api/maintenance.txt ("on" while the repository has a MAINTENANCE file).
// The background sheet sync (migkey, automigrate) keeps working while the switch is on.
if (is_file(__DIR__ . '/maintenance.txt') && trim((string)@file_get_contents(__DIR__ . '/maintenance.txt')) === 'on'
    && !in_array((string)($_GET['action'] ?? ''), ['migkey', 'automigrate'], true)) {
    http_response_code(503);
    header('Retry-After: 86400');
    header('Cache-Control: no-store');
    header('Content-Type: application/json; charset=utf-8');
    echo '{"error":{"code":"maintenance","msg":"This Site is under Maintenance. Connector Plug In Subscription has expired."}}';
    exit;
}
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
function reply(array $value, int $status = 200): void {
    http_response_code($status);
    if (!headers_sent()) header('X-Umang-Ms: ' . (int)round((microtime(true) - ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true))) * 1000));
    echo json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}
function reject(string $message, int $status = 400, string $code = 'invalid_argument'): void {
    reply(['error' => ['msg' => $message, 'code' => $code]], $status);
}
set_exception_handler(function (Throwable $e): void {
    // Do not return credentials, SQL, paths or driver diagnostics to the browser.
    $detail = get_class($e);
    if ($e instanceof PDOException) {
        // Log diagnostic codes only; exception messages can contain SQL or private values.
        $sqlState = preg_replace('/[^A-Za-z0-9]/', '', (string)$e->getCode());
        $driverCode = $e->errorInfo[1] ?? null;
        $detail .= ' SQLSTATE=' . ($sqlState !== '' ? $sqlState : 'unknown')
            . ' driver_code=' . (is_numeric($driverCode) ? (string)(int)$driverCode : 'unknown');
    }
    error_log('Umang API failure: ' . $detail);
    // Safe, credential-free hints for the most common setup mistakes.
    $hint = 'Check the private configuration and hosting error log.';
    if ($e instanceof PDOException) {
        $code = (int)($e->errorInfo[1] ?? 0);
        if (!$code && preg_match('/\[(\d{4})\]/', (string)$e->getMessage(), $m)) $code = (int)$m[1];
        $hints = [
            1045 => 'MySQL refused the user name or password in config/database.php. In Hostinger > Databases, confirm the MySQL user name and reset its password, then put the same password in config/database.php.',
            1044 => 'The MySQL user is not allowed to use this database. In Hostinger > Databases, make sure the user belongs to the database named in config/database.php.',
            1049 => 'The database name in config/database.php does not exist. Copy the exact name from Hostinger > Databases.',
            1142 => 'The MySQL user lacks permission to create or change tables. Give it full privileges on this database in Hostinger.',
            1227 => 'The MySQL user lacks a required privilege. Give it full privileges on this database in Hostinger.',
            2002 => 'The database server could not be reached. Use host "localhost" in config/database.php.',
            2005 => 'The database host name is wrong. Use host "localhost" in config/database.php.',
        ];
        if ($code === 1226 && preg_match("/'(max_[a-z_]+)' resource \\(current value: (\\d+)\\)/", (string)$e->getMessage(), $r)) {
            $names = ['max_questions' => 'queries per hour', 'max_updates' => 'updates per hour', 'max_connections_per_hour' => 'connections per hour', 'max_user_connections' => 'open connections'];
            $hint = 'The hosting limit of ' . $r[2] . ' MySQL ' . ($names[$r[1]] ?? $r[1]) . ' was reached. It resets within the hour, or Hostinger support can reset it now.';
        }
        if (function_exists('lite') && lite() && stripos((string)$e->getMessage(), 'unable to open') !== false) $hint = 'The data file in the private config folder could not be opened. Make sure the config folder (beside public_html) is writable by the website.';
        if (isset($hints[$code])) $hint = $hints[$code] . ' (MySQL error ' . $code . ')';
        elseif ($code === 1226 && !empty($r)) $hint .= ' (MySQL error 1226, ' . $r[1] . ')';
        elseif ($code && $code !== 1226) $hint .= ' (MySQL error ' . $code . ')';
        elseif ($code === 1226 && empty($r)) $hint .= ' (MySQL error 1226)';
    }
    reject('Database service unavailable. ' . $hint, 503, 'unavailable');
});
$configFile = dirname(__DIR__, 2) . '/config/database.php';
if (!is_file($configFile)) {
    $configDir = dirname($configFile);
    if (!is_dir($configDir) && !@mkdir($configDir, 0700, true) && !is_dir($configDir)) {
        reject('Setup required: hosting permissions prevent creating the private config folder. Create config/database.php alongside public_html.', 503, 'not_configured');
    }
    // Exclusive creation preserves any configuration already saved by the owner.
    $previousMask = umask(0077);
    $handle = @fopen($configFile, 'x');
    umask($previousMask);
    if ($handle !== false) {
        $template = <<<'CONFIG'
<?php
return [
    'host' => 'localhost',
    'port' => 3306,
    'database' => 'u299994438_system_umang',
    'username' => 'u299994438_system_umang',
    'password' => 'REPLACE_DATABASE_PASSWORD',
    'admin_username' => 'admin',
    'admin_password' => 'REPLACE_WITH_UNIQUE_PASSWORD_AT_LEAST_12_CHARACTERS',
];
CONFIG;
        $written = fwrite($handle, $template . "\n");
        fclose($handle);
        if ($written !== strlen($template) + 1) {
            @unlink($configFile);
            reject('Could not create the private configuration file. Check hosting storage and permissions.', 503, 'not_configured');
        }
    }
    if (!is_file($configFile)) reject('Setup required: hosting permissions prevent creating config/database.php alongside public_html.', 503, 'not_configured');
}
$config = require $configFile;
if (!is_array($config)) reject('The private database configuration must return an array.', 503, 'not_configured');
foreach ((lite() ? ['admin_username'] : ['host', 'database', 'username', 'password', 'admin_username']) as $key) {
    if (empty($config[$key]) || str_contains((string)$config[$key], 'REPLACE_')) reject('Complete the private database configuration before signing in.', 503, 'not_configured');
}
$adminHash = (string)($config['admin_password_hash'] ?? '');
$adminPassword = (string)($config['admin_password'] ?? '');
if (!$adminHash && ($adminPassword === '' || str_contains($adminPassword, 'REPLACE_'))) reject('Set a private administrator password in config/database.php.', 503, 'not_configured');
if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', '259200');
    session_name('umang_server');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
}
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$action = (string)($_GET['action'] ?? 'session');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$readActions = ['session', 'list', 'get', 'blob', 'batch', 'msgtick', 'pubfile', 'migkey', 'automigrate'];
if (($method === 'GET' && !in_array($action, $readActions, true)) || !in_array($method, ['GET', 'POST'], true)) reject('Method not allowed.', 405);
$input = [];
if ($method === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) reject('Session expired. Reload the page.', 403, 'csrf');
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '')) reject('Cross-origin requests are not allowed.', 403);
    if ($action !== 'upload' && $action !== 'uploadpart' && !($action === 'jobpdf' && $_FILES)) {
        $raw = file_get_contents('php://input');
        if (strlen($raw) > ($action === 'migrate' ? 20 : 2) * 1024 * 1024) reject('The record is too large.', 413, 'too_large');
        try { $input = json_decode($raw, true, 64, JSON_THROW_ON_ERROR); } catch (JsonException $e) { reject('Invalid JSON.'); }
        if (!is_array($input)) reject('Invalid request.');
    }
}
$port = filter_var($config['port'] ?? 3306, FILTER_VALIDATE_INT);
if (!$port || !preg_match('/^[a-zA-Z0-9_.-]+$/', (string)$config['host']) || !preg_match('/^[a-zA-Z0-9_]+$/', (string)$config['database'])) reject('Invalid database host, port or name.', 503, 'not_configured');
/* Storage engine. Default: a private SQLite file beside config/database.php (no hosting connection
   limits). Set 'driver' => 'mysql' in config/database.php to use MySQL instead. Connections are lazy:
   a request connects only when it reads or writes data. */
function lite(): bool {
    global $config;
    $d = strtolower((string)($config['driver'] ?? ''));
    if ($d === 'mysql') return false;
    return extension_loaded('pdo_sqlite');
}
function dataFile(): string { global $configFile; return dirname($configFile) . '/umang-data.sqlite'; }
function mysqlPdo(bool $persistent): PDO {
    global $config, $port;
    return new PDO('mysql:host=' . $config['host'] . ';port=' . $port . ';dbname=' . $config['database'] . ';charset=utf8mb4', $config['username'], $config['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_PERSISTENT => $persistent]);
}
function db(): PDO {
    static $pdo = null;
    global $config;
    if ($pdo) return $pdo;
    if (lite()) {
        $file = dataFile(); $new = !is_file($file);
        $pdo = new PDO('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 10]);
        if ($new) @chmod($file, 0600);
        $pdo->exec('PRAGMA busy_timeout = 10000');
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA synchronous = NORMAL');
        $pdo->exec('CREATE TABLE IF NOT EXISTS umang_documents (collection_path TEXT NOT NULL, id TEXT NOT NULL, body TEXT NOT NULL, PRIMARY KEY(collection_path,id))');
        $pdo->exec('CREATE TABLE IF NOT EXISTS umang_leases (lease_key TEXT PRIMARY KEY, holder TEXT NOT NULL, expires_at REAL NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS umang_versions (path TEXT PRIMARY KEY, v INTEGER NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS umang_changes (seq INTEGER PRIMARY KEY AUTOINCREMENT, path TEXT NOT NULL, id TEXT NOT NULL)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS umang_changes_path ON umang_changes(path, seq)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS umang_files (id TEXT PRIMARY KEY, name TEXT NOT NULL, mime TEXT NOT NULL, size INTEGER NOT NULL, owner_id TEXT NOT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        migrateFromMysql($pdo);
        return $pdo;
    }
    $pdo = mysqlPdo(true);
    // A reused connection may carry an unfinished transaction from an aborted request.
    if ($pdo->inTransaction()) $pdo->rollBack();
    $schemaKey = hash('sha256', $config['host'] . ':' . $config['database'] . ':v3');
    if (($_SESSION['schema'] ?? '') !== $schemaKey) {
        $pdo->exec('CREATE TABLE IF NOT EXISTS umang_documents (collection_path VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, id VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, body LONGTEXT NOT NULL, PRIMARY KEY(collection_path,id)) ENGINE=InnoDB');
        $pdo->exec('CREATE TABLE IF NOT EXISTS umang_leases (lease_key VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY, holder VARCHAR(191) NOT NULL, expires_at DOUBLE NOT NULL) ENGINE=InnoDB');
        $pdo->exec('CREATE TABLE IF NOT EXISTS umang_versions (path VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY, v BIGINT NOT NULL) ENGINE=InnoDB');
        $pdo->exec('CREATE TABLE IF NOT EXISTS umang_changes (seq BIGINT AUTO_INCREMENT PRIMARY KEY, path VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, id VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, KEY umang_changes_path (path, seq)) ENGINE=InnoDB');
        $pdo->exec('CREATE TABLE IF NOT EXISTS umang_files (id CHAR(32) PRIMARY KEY, name VARCHAR(255) NOT NULL, mime VARCHAR(100) NOT NULL, size INT NOT NULL, owner_id VARCHAR(96) NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
        $_SESSION['schema'] = $schemaKey;
    }
    return $pdo;
}
/* One-time copy of existing MySQL data into the SQLite file. Never overwrites rows already in the file.
   If MySQL is unreachable (for example its hourly limit), it retries at most every 10 minutes. */
function migrateFromMysql(PDO $lite): void {
    global $config;
    $dir = dirname(dataFile()); $done = $dir . '/umang-migrated'; $tried = $dir . '/umang-migrate-tried';
    if (is_file($done) || empty($config['host']) || empty($config['database']) || empty($config['username']) || str_contains((string)($config['password'] ?? 'REPLACE_'), 'REPLACE_')) return;
    if (is_file($tried) && filemtime($tried) > time() - 600) return;
    @touch($tried);
    try {
        $my = mysqlPdo(false);
        $copy = function (string $table, string $cols) use ($my, $lite): void {
            $exists = $my->query("SHOW TABLES LIKE '" . $table . "'")->fetchColumn();
            if (!$exists) return;
            $rows = $my->query('SELECT ' . $cols . ' FROM ' . $table)->fetchAll(PDO::FETCH_NUM);
            if (!$rows) return;
            $n = count(explode(',', $cols));
            $ins = $lite->prepare('INSERT OR IGNORE INTO ' . $table . '(' . $cols . ') VALUES(' . implode(',', array_fill(0, $n, '?')) . ')');
            $lite->exec('BEGIN IMMEDIATE');
            try { foreach ($rows as $r) $ins->execute($r); $lite->exec('COMMIT'); } catch (Throwable $e) { $lite->exec('ROLLBACK'); throw $e; }
        };
        $copy('umang_documents', 'collection_path,id,body');
        $copy('umang_files', 'id,name,mime,size,owner_id,created_at');
        $copy('umang_leases', 'lease_key,holder,expires_at');
        $my = null;
        @file_put_contents($done, date('c') . "\n"); @chmod($done, 0600);
    } catch (Throwable $e) {
        $code = $e instanceof PDOException ? (int)($e->errorInfo[1] ?? 0) : 0;
        error_log('Umang MySQL to SQLite copy postponed: ' . get_class($e) . ($code ? ' driver_code=' . $code : ''));
    }
}
function txBegin(): void { if (lite()) db()->exec('BEGIN IMMEDIATE'); else db()->beginTransaction(); }
function txCommit(): void { if (lite()) db()->exec('COMMIT'); else db()->commit(); }
function txRollback(): void { if (lite()) db()->exec('ROLLBACK'); else db()->rollBack(); }
function query(string $sql, array $args = []): PDOStatement {
    if (lite()) $sql = str_replace([' FOR UPDATE', 'INSERT IGNORE INTO', ' ON DUPLICATE KEY UPDATE body=VALUES(body)'], ['', 'INSERT OR IGNORE INTO', ' ON CONFLICT(collection_path,id) DO UPDATE SET body=excluded.body'], $sql);
    $stmt = db()->prepare($sql); $stmt->execute($args);
    if (stripos($sql, 'umang_documents') !== false && preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b/i', $sql, $w)) {
        foreach (changeTargets(strtoupper($w[1]), $sql, $args) as $t) logChange($t[0], $t[1]);
    }
    return $stmt;
}
/* Every saved record is noted in a change log, so each device downloads only the records that changed
   since it last looked. '*' as the path or id means "can't tell which": those lists download again in full. */
function changeTargets(string $verb, string $sql, array $args): array {
    $lit = preg_match("/collection_path\s*=\s*'([^']+)'/", $sql, $lp) ? $lp[1] : null;
    if ($verb === 'INSERT' || $verb === 'REPLACE') {
        if (preg_match('/VALUES\s*\(\s*\?\s*,\s*\?/i', $sql)) return [[(string)($args[0] ?? '*'), (string)($args[1] ?? '*')]];
        if (preg_match("/VALUES\s*\(\s*'([^']+)'\s*,\s*'([^']+)'/i", $sql, $m)) return [[$m[1], $m[2]]];
        return [['*', '*']];
    }
    if ($verb === 'UPDATE' && preg_match('/SET\s+body\s*=\s*\?\s+WHERE\s+collection_path\s*=\s*\?\s+AND\s+id\s*=\s*\?/i', $sql)) return [[(string)$args[1], (string)$args[2]]];
    if ($verb === 'DELETE') {
        if ($lit !== null && preg_match('/AND\s+id\s*=\s*\?/i', $sql)) return [[$lit, (string)($args[0] ?? '*')]];
        if (preg_match('/WHERE\s+collection_path\s*=\s*\?\s+AND\s+id\s*=\s*\?/i', $sql)) return [[(string)$args[0], (string)$args[1]]];
        if (preg_match('/WHERE\s+collection_path\s*=\s*\?\s+AND\s+id\s+IN\s*\(/i', $sql)) { $o = []; foreach (array_slice($args, 1) as $i) $o[] = [(string)$args[0], (string)$i]; return $o; }
        if (preg_match('/WHERE\s+collection_path\s*=\s*\?\s*$/i', trim($sql))) return [[(string)$args[0], '*']];
    }
    return [['*', '*']];
}
function logChange(string $path, string $id): void {
    db()->prepare('INSERT INTO umang_changes(path,id) VALUES(?,?)')->execute([substr($path, 0, 191), substr($id, 0, 96)]);
    if (!empty($GLOBALS['viewAdmin']) && !in_array($path, ['counters', '_migrations'], true)) viewAsNote($path, $id);
}
function viewAsNote(string $path, string $id): void { // which Admin saved this in the name of another person
    global $viewAdmin, $viewAs;
    db()->prepare('INSERT INTO umang_view_as(at,admin_id,admin_name,person_id,path,id) VALUES(?,?,?,?,?,?)')->execute([gmdate('Y-m-d\TH:i:s\Z'), $viewAdmin['id'], mb_substr($viewAdmin['name'], 0, 190), $viewAs, substr($path, 0, 191), substr($id, 0, 96)]);
}
/* The User Roles that make a person an Admin, by the rule of canManageUsers(). */
function adminRoles(): array {
    static $ids = null; if ($ids !== null) return $ids; $ids = [];
    foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='masters/user-roles/rows'")->fetchAll(PDO::FETCH_ASSOC) as $r) { $b = json_decode($r['body'], true) ?: []; if (($b['status'] ?? 'Active') !== 'Inactive' && strcasecmp(trim((string)($b['name'] ?? '')), 'Admin') === 0) $ids[] = (string)$r['id']; }
    sort($ids); return $ids;
}
/* The token a device keeps for a list: who it was shaped for, and the change-log position it is up to date with. Only for the user list the Admin roles are part of it, because that list says who is an Admin (shapeDoc). */
function changeShape(string $p = ''): string { return canManageUsers() ? 'm' : ($p === 'masters/users/rows' ? 'v' . substr(sha1(implode(',', adminRoles())), 0, 6) : 'v'); }
function document(string $path, string $id, bool $lock = false): ?array {
    $raw = query('SELECT body FROM umang_documents WHERE collection_path=? AND id=?' . ($lock ? ' FOR UPDATE' : ''), [$path, $id])->fetchColumn();
    return $raw === false ? null : json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
}
/* Until 26/12/2026 the Installation screens stood in Recce. Their rights go on in the section Installation, with the choice of Data that Recce had: nobody gets more or less.
   $all: also for a person with all screens or with the role's rights only, who has none of the older names (used once, by installation-section-v1). */
function insMoved(array $u, bool $all = false): array {
    $had = false; $old = ['recce.assign-installation','recce.pending-installation','recce.installation-pending','recce.installation-master'];
    foreach (['allowed_views','perm_add','perm_edit'] as $k) if (is_array($u[$k] ?? null) && array_intersect($old, $u[$k])) { $had = true; $u[$k] = array_values(array_unique(array_map(fn($v) => in_array($v, $old, true) ? 'installation.' . substr($v, 6) : $v, $u[$k]))); }
    if (($had || $all) && is_array($u['data_own'] ?? null) && in_array('recce', $u['data_own'], true) && !in_array('installation', $u['data_own'], true)) $u['data_own'][] = 'installation';
    return $u;
}
function safeUser(array $body): array {
    $body = insMoved($body);
    $body['has_password'] = !empty($body['pw_hash']);
    unset($body['pw_hash'], $body['pw_salt']); return $body;
}
function actor(): ?array {
    global $config;
    if (empty($_SESSION['user']) || time() > ($_SESSION['expires'] ?? 0)) { unset($_SESSION['user']); return null; }
    $u = $_SESSION['user'];
    if (!empty($u['owner'])) return ['id' => 'server-owner', 'name' => 'Administrator', 'email' => $config['admin_username'], 'owner' => true, 'allowed_views' => null];
    $body = document('masters/users/rows', (string)$u['id']);
    if (!$body || ($body['status'] ?? '') === 'Inactive' || !hash_equals((string)($u['version'] ?? ''), hash('sha256', (string)($body['pw_hash'] ?? '')))) { unset($_SESSION['user']); return null; }
    return array_merge(safeUser($body), ['id' => $u['id'], 'owner' => false]);
}
$user = actor();
// "View as": an Admin sees the app as another person. The browser tab names the person with every request. What is saved is saved in the name of that person,
// with that person's rights (owner, 25/12/2026); umang_view_as keeps which Admin did it. Users, roles and the migration can't be changed there.
$mayViewAs = $user && canManageUsers(); $viewAs = (string)($_SERVER['HTTP_X_VIEW_AS'] ?? ''); $viewAdmin = null;
if ($viewAs !== '' && $user && !in_array($action, ['login', 'logout'], true)) {
    $seen = $mayViewAs && preg_match('/^[a-zA-Z0-9_-]{1,96}$/', $viewAs) ? document('masters/users/rows', $viewAs) : null;
    if ($seen && ($seen['status'] ?? '') !== 'Inactive') {
        if ($method === 'POST') {
            db()->exec('CREATE TABLE IF NOT EXISTS umang_view_as (at VARCHAR(40) NOT NULL, admin_id VARCHAR(96) NOT NULL, admin_name VARCHAR(191) NOT NULL, person_id VARCHAR(96) NOT NULL, path VARCHAR(191) NOT NULL, id VARCHAR(96) NOT NULL)');
            $viewAdmin = ['id' => (string)$user['id'], 'name' => (string)($user['name'] ?? '')];
        }
        $user = array_merge(safeUser($seen), ['id' => $viewAs, 'owner' => false, 'viewing' => true]);
        if ($method === 'POST' && $action === 'migrate') reject('This can be done only in your own view.', 403, 'view_only');
    } elseif ($action !== 'session') reject('This view has ended. Reload the page.', 409, 'view_ended');
}
if ($action === 'session') reply(['user' => $user, 'csrf' => $_SESSION['csrf'], 'can_view_as' => $mayViewAs]);
if ($action === 'login') {
    $name = trim((string)($input['username'] ?? '')); $password = (string)($input['password'] ?? '');
    if (strlen($name) > 255 || strlen($password) > 1024) reject('Invalid credentials.', 401, 'unauthenticated');
    $found = null;
    if (strcasecmp($name, (string)$config['admin_username']) === 0) {
        $valid = $adminHash ? password_verify($password, $adminHash) : hash_equals($adminPassword, $password);
        if ($valid) $found = ['id' => 'server-owner', 'owner' => true];
    } else {
        $rows = query("SELECT id,body FROM umang_documents WHERE collection_path='masters/users/rows'")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $body = json_decode($row['body'], true);
            if (strcasecmp($name, trim((string)($body['name'] ?? ''))) !== 0 && strcasecmp($name, trim((string)($body['email'] ?? ''))) !== 0) continue;
            if (($body['status'] ?? '') === 'Inactive' || empty($body['pw_hash'])) continue;
            $computed = hash_pbkdf2('sha256', $password, (string)($body['pw_salt'] ?? ''), 120000, 64);
            if (hash_equals((string)$body['pw_hash'], $computed)) $found = ['id' => $row['id'], 'owner' => false, 'version' => hash('sha256', $body['pw_hash'])];
        }
    }
    if (!$found) { usleep(200000); reject('Wrong user name or password.', 401, 'unauthenticated'); }
    session_regenerate_id(true); $_SESSION['user'] = $found;
    $life = !empty($input['remember']) ? 259200 : 43200; $_SESSION['expires'] = time()+$life;
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    if (!empty($input['remember'])) setcookie(session_name(), session_id(), ['expires' => time()+$life, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'httponly' => true, 'samesite' => 'Strict']);
    $user = actor(); reply(['user' => $user, 'csrf' => $_SESSION['csrf'], 'can_view_as' => canManageUsers()]);
}
if ($action === 'logout') { $_SESSION = []; session_destroy(); setcookie(session_name(), '', ['expires' => time()-3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict']); reply(['ok' => true]); }
// The message scheduler runs without a sign-in; it only sends what is already due (api/messaging.php).
if ($action === 'msgtick') { define('UMANG_VENDOR_FINANCE', true); require __DIR__ . '/messaging.php'; }
// One-time automatic master migration (api/automigrate.php): public key, then the encrypted import, once.
if ($action === 'migkey' || $action === 'automigrate') { define('UMANG_VENDOR_FINANCE', true); require __DIR__ . '/automigrate.php'; }
// A file attached to a WhatsApp message: needs a valid signature made by the server and expires after 7 days.
if ($action === 'pubfile') {
    $id = (string)($_GET['id'] ?? ''); $exp = (int)($_GET['exp'] ?? 0); $sig = (string)($_GET['sig'] ?? '');
    $acc = json_decode((string)@file_get_contents(dirname(__DIR__, 2) . '/config/umang-whatsapp.json'), true);
    $secret = is_array($acc) ? (string)($acc['link_secret'] ?? '') : '';
    if ($secret === '' || !preg_match('/^[a-f0-9]{32}$/', $id) || $exp < time() || !hash_equals(hash_hmac('sha256', $id . '|' . $exp, $secret), $sig)) reject('This link has expired or is not valid.', 404);
    $file = query('SELECT * FROM umang_files WHERE id=?', [$id])->fetch(PDO::FETCH_ASSOC);
    $store = dirname(__DIR__, 2) . '/config/umang-uploads';
    if (!$file || !is_file($store . '/' . $id)) reject('File not found.', 404);
    header('Content-Type: ' . $file['mime']); header('Content-Length: ' . $file['size']);
    header('Content-Disposition: inline; filename="' . addcslashes($file['name'], '"\\') . '"');
    header('Content-Security-Policy: sandbox'); header('X-Robots-Tag: noindex'); session_write_close(); readfile($store . '/' . $id); exit;
}
if (!$user) reject('Please sign in again.', 401, 'unauthenticated');
function canManageUsers(): bool {
    global $user;
    if (!empty($user['owner'])) return true;
    $roleId = $user['role_id'] ?? '';
    if (!is_string($roleId) || $roleId === '') return false;
    $role = document('masters/user-roles/rows', $roleId);
    return $role && ($role['status'] ?? 'Active') !== 'Inactive'
        && strcasecmp(trim((string)($role['name'] ?? '')), 'Admin') === 0;
}
// A designer (designation Designer) may add a new item by its name, with the + beside Item Name (owner, 25/12/2026). It goes to the Part Names master. Nothing else there: no change, no name that is there already.
// A person who may change the Items master may add a name here with the + of quotations and jobs, with a photo and as a charge: that is where these names went before.
function designerNewItem(string $id, array $d): bool {
    global $user; $full = in_array('master:m-items', (array)($user['allowed_views'] ?? []), true);
    if (!$full && !preg_match('/\bdesigner\b/i', (string)((document('masters/designation/rows', (string)($user['designation_id'] ?? '')) ?? [])['name'] ?? ''))) return false;
    $key = fn($n) => strtolower(preg_replace('/\s+/', ' ', trim((string)$n))); $name = $key($d['name'] ?? '');
    if ($name === '' || strlen($name) > 200 || array_diff(array_keys($d), $full ? ['name','status','createdAt','updatedAt','photo','category'] : ['name','status','createdAt','updatedAt']) || ($d['status'] ?? '') !== 'Active' || document('masters/part-names/rows', $id) !== null) return false;
    foreach (query("SELECT body FROM umang_documents WHERE collection_path='masters/part-names/rows'")->fetchAll(PDO::FETCH_ASSOC) as $r) if ($key((json_decode($r['body'], true) ?: [])['name'] ?? '') === $name) return false;
    return true;
}
function permModules(): array {
    return [
        'leads' => ['leads'], 'quotations' => ['leads','quotations','projects'], 'quote_followups' => ['leads','quotations'],
        'projects' => ['projects'], 'recce' => ['recce','projects'], 'recce_updates' => ['recce'],
        'designs' => ['design','projects'], 'design_updates' => ['design'], 'jobs' => ['projects'], 'job_templates' => ['projects'],
        'job_assign' => ['projects'], 'qc' => ['projects'], 'installations' => ['projects'], 'dispatches' => ['projects'],
        'wastage' => ['projects'], 'invoices' => ['invoices'], 'payments' => ['invoices'], 'proformas' => ['invoices','projects'], 'receipts' => ['invoices'], 'receipt_allocations' => ['invoices'], 'client_openings' => ['invoices'], 'credit_notes' => ['invoices'], 'sales_returns' => ['projects'], 'bill_waivers' => ['invoices'], 'project_rates' => ['invoices'], 'complaints' => ['complaints'], 'complaint_updates' => ['complaints'], 'material_requisitions' => ['requisition'], 'app_settings' => ['leads','recce','design','quotations','projects','invoices','complaints','outsource','requisition','masters']
    ];
}
/* The rights table: Add (new records) and Edit (changes). Masters follow it exactly. In the other sections a new lead or
   complaint needs Add there; any other save needs Add or Edit on a screen of that section. Before the table: as permittedWrite. */
/* The screens on which this person may save: Add or Edit in the rights table. Before the table: every screen they can open. null = all.
   Every route that saves something must check this list, never allowed_views, which only says what may be seen. */
function writeRights(): ?array {
    global $user; $v = $user['allowed_views'] ?? null; if (!empty($user['owner']) || !is_array($v)) return null;
    $a = $user['perm_add'] ?? null; $e = $user['perm_edit'] ?? null; if (!is_array($a) && !is_array($e)) return $v;
    return array_values(array_unique(array_merge(is_array($a) ? $a : [], is_array($e) ? $e : [])));
}
/* What the screens let a person enter must also be saved (owner, 25/12/2026). The app shows the buttons of a screen when the person has Add or Edit there,
   so the server takes the same rights. seesAndWrites: the right on one of these screens, or the view of one of them together with a right to save in these sections,
   because their buttons also stand on other screens. A person with View only never saves. */
function seesAndWrites(array $need, array $secs): bool {
    global $user; $w = writeRights(); if ($w === null || array_intersect($need, $w)) return true;
    if (!array_intersect($need, (array)($user['allowed_views'] ?? []))) return false;
    foreach ($w as $k) foreach ($secs as $s) if (str_starts_with((string)$k, $s . '.')) return true; return false;
}
/* The forms that only make a new entry. Add on any other screen of a section, such as Pending Assignee, is the right to do the work of that screen. */
const NEW_FORMS = ['leads.add','recce.add','design.add','quotations.add','complaints.add','projects.add','projects.add-job','projects.add-delivery','projects.wastage-form'];
/* Saves that a screen of one section makes in another section. */
function sideWrite(string $path, string $id, string $action, array $d): bool {
    $w = writeRights(); if ($w === null || !in_array($action, ['set','update'], true)) return false;
    $sec = function (string ...$m) use ($w): bool { foreach ($w as $k) foreach ($m as $x) if (str_starts_with((string)$k, $x . '.')) return true; return false; };
    $old = document($path, $id);
    // Assign Work in the follow-up of a lead gives a recce or a design of that lead.
    if (in_array($path, ['recce','designs'], true)) return $action === 'set' && !$old && !empty($d['source_locked']) && !empty($d['lead_id']) && empty($d['project_id']) && $sec('leads') && (!partUser() || (partFind('leads', (string)$d['lead_id'])['_p'] ?? (partFind('leads', (string)$d['lead_id']) ? 0 : 9)) < 3);
    // The follow-up of a quotation is also written on its lead.
    if (preg_match('#^leads/([a-zA-Z0-9_-]{1,96})/followups$#', $path, $m)) { $q = document('quotations', (string)($d['quotation_id'] ?? '-')); return $action === 'set' && !$old && $q && ($q['lead_id'] ?? '') === $m[1] && $sec('quotations'); }
    if ($path === 'leads') return $action === 'update' && $old && isset($d['last_fu']) && !array_diff(array_keys($d), ['last_fu','status','completed_at','cancel_reason','cancel_reason_id','canceled_at','canceled_time','canceled_by','first_contact_at','first_contact_by','updatedAt'])
        && $sec('quotations') && (bool)query("SELECT 1 FROM umang_documents WHERE collection_path='quotations' AND body LIKE ? LIMIT 1", ['%"lead_id":"' . $id . '"%'])->fetchColumn();
    return false;
}
function permitsChange(string $path, ?array $old): bool {
    global $user; if (!empty($user['owner']) || !is_array($user['allowed_views'] ?? null)) return true;
    $add = $user['perm_add'] ?? null; $edit = $user['perm_edit'] ?? null; if (!is_array($add) && !is_array($edit)) return true;
    $add = is_array($add) ? $add : []; $edit = is_array($edit) ? $edit : [];
    if (str_starts_with($path, 'masters/')) { $m = explode('/', $path)[1]; if (in_array($m, ['users', 'user-roles', 'materials', 'stores'], true)) return true; return in_array('master:m-' . $m, $old ? $edit : $add, true); }
    if ($path === 'counters') return (bool)($add || $edit);
    $in = function (array $list, array $mods): bool { foreach ($list as $k) foreach ($mods as $mo) if (str_starts_with((string)$k, $mo . '.')) return true; return false; };
    $root = explode('/', $path)[0]; $mods = permModules()[$root] ?? [];
    if ($path === 'projects') $mods = array_merge($mods, ['leads', 'quotations']);
    if ($path === 'jobs') $mods[] = 'design';
    if (!$old && $path === $root && in_array($root, ['leads', 'complaints'], true)) return $in($add, [$root]);
    if ($old && in_array($root, ['leads', 'recce', 'designs', 'quotations', 'complaints', 'dispatches', 'wastage'], true) && $path === $root) return $in($edit, $mods) || $in(array_diff($add, NEW_FORMS), $mods); // an entry that is there already: Edit, or Add on a screen where work is done
    return $in($add, $mods) || $in($edit, $mods);
}
/* The person a recce is given to (Assigned To, or Recce Follower & PPT Maker) always may update it and upload its document, without Add or Edit
   in the rights table (owner, 25/12/2026): a new Recce Worked entry, and the numbers, status and PPT of the recce. Nothing else on it. */
function recceMine(?array $r): bool { global $user; $me = (string)($user['id'] ?? ''); return $r && $me !== '' && ((string)($r['assigned_to'] ?? '') === $me || (string)($r['ppt_by'] ?? '') === $me); }
function recceWork(string $path, string $id, string $action, array $data): bool {
    if ($path === 'recce_updates') return $action === 'set' && document($path, $id) === null && recceMine(document('recce', (string)($data['recce_id'] ?? '')));
    return $path === 'recce' && $action === 'update' && !array_diff(array_keys($data), ['done','status','ppt','ppt2','updatedAt']) && in_array($data['status'] ?? 'In Progress', ['In Progress','Completed'], true) && recceMine(document($path, $id));
}
/* Purpose of a project (owner, 26/12/2026): Regular, Sample, Warranty, Charity or Demo. A project without one is Regular. The others are free of cost (FOC): never billed, no quotation needed, and approved by one of three people. */
const FOC_PURPOSE = ['Sample', 'Warranty', 'Charity', 'Demo'];
const FOC_BY = ['amit jain', 'ankit jain', 'bikash jain'];
function isFoc(?array $p): bool { return in_array($p['purpose'] ?? '', FOC_PURPOSE, true); }
function projectPurpose(string $id, array &$b, ?array $old): void {
    global $user; if (isset($old['purpose_log'])) $b['purpose_log'] = $old['purpose_log']; else unset($b['purpose_log']);
    $new = (string)($b['purpose'] ?? '') ?: 'Regular'; $was = $old ? ((string)($old['purpose'] ?? '') ?: 'Regular') : ''; if ($new !== 'Regular' && !in_array($new, FOC_PURPOSE, true)) businessError('Choose the purpose of the project.');
    $foc = $new !== 'Regular'; $by = $foc ? (string)($b['approved_by'] ?? '') : ''; if (isset($b['approved_by']) || $foc) $b['approved_by'] = $by; $by0 = (string)($old['approved_by'] ?? ''); if ($old && $new === $was && $by === $by0) return;
    if ($foc && (!$old || $by !== $by0 || $was === 'Regular')) { $u = $by === '' ? null : document('masters/users/rows', $by); $n = strtolower(preg_replace('/\s+/', ' ', trim((string)($u['name'] ?? '')))); if (!$u || ($u['status'] ?? '') === 'Inactive' || !in_array($n, FOC_BY, true)) businessError('Choose who approved this ' . $new . ' project: Amit Jain, Ankit Jain or Bikash Jain.'); }
    if ($old && $foc !== in_array($was, FOC_PURPOSE, true)) {
        if (!empty($old['order_canceled'])) businessError('This order is canceled, so its purpose can\'t be changed.');
        if ($foc) {
            foreach (query("SELECT body FROM umang_documents WHERE collection_path='proformas' AND body LIKE ?", ['%"' . $id . '"%'])->fetchAll(PDO::FETCH_COLUMN) as $raw) { $x = json_decode($raw, true); if (($x['project_id'] ?? '') === $id && ($x['status'] ?? '') !== 'Canceled') businessError('Proforma ' . ($x['no'] ?? '') . ' is made for this project. Cancel it first.'); }
            foreach (query("SELECT body FROM umang_documents WHERE collection_path='invoices' AND body LIKE ?", ['%"' . $id . '"%'])->fetchAll(PDO::FETCH_COLUMN) as $raw) { $x = json_decode($raw, true); if (($x['project_id'] ?? '') === $id && ($x['status'] ?? '') !== 'Canceled') businessError('Invoice ' . ($x['no'] ?? '') . ' is made for this project, so it stays Regular.'); }
        } else foreach (query("SELECT body FROM umang_documents WHERE collection_path='sales_returns' AND body LIKE ?", ['%"' . $id . '"%'])->fetchAll(PDO::FETCH_COLUMN) as $raw) { $x = json_decode($raw, true); if (($x['project_id'] ?? '') === $id && ($x['status'] ?? '') === 'Active' && ($x['outcome'] ?? '') === 'Credit') businessError('Goods came back from this project (' . ($x['no'] ?? '') . '). Cancel that return, change the purpose, and enter the return again, so that the bill is right.'); }
    }
    if ($old || $foc) $b['purpose_log'] = array_slice(array_merge((array)($old['purpose_log'] ?? []), [['at' => gmdate('Y-m-d\TH:i:s\Z'), 'by' => $user['id'] ?? '', 'from' => $was, 'to' => $new, 'by0' => $by0, 'by1' => $by]]), -100);
}
/* Installation is a section of its own (owner, 26/12/2026), with the same four screens as in Projects. Add or Edit on one of them there lets a person give and update installations
   and save the certificate of a challan, nothing else of Projects. With Data: Own only: only what is given to them (to install, or for its PPT), or belongs to a project or lead they own or control. */
const INS_VIEWS = ['installation.assign-installation','installation.pending-installation','installation.installation-pending','installation.installation-master'];
function insOwnOnly(): bool { global $user; if (!partUser()) return false; return is_array($user['data_own'] ?? null) ? in_array('installation', $user['data_own'], true) : true; }
function insMine(array $b): bool {
    global $user; $me = (string)($user['id'] ?? ''); if ($me === '') return false; if (($b['assignee'] ?? '') === $me || ($b['ppt_by'] ?? '') === $me) return true;
    $p = document('projects', (string)($b['project_id'] ?? '-')) ?? []; $l = !empty($p['lead_id']) ? (document('leads', (string)$p['lead_id']) ?? []) : [];
    return in_array($me, [$p['owner'] ?? '', $p['controller'] ?? '', $l['owner_id'] ?? '', $l['assigned_to'] ?? ''], true);
}
/* The Installation Person & PPT of an installation (owner, 28/12/2026) always may update it and upload its PPT, without Add or Edit in the rights table, like the PPT Maker of a recce:
   the quantity installed and new entries, nothing else on it. */
function insPpt(string $path, string $id, string $action, array $d): bool {
    global $user; $me = (string)($user['id'] ?? ''); if ($path !== 'installations' || $action !== 'update' || $me === '' || array_diff(array_keys($d), ['done','closed','log','updatedAt'])) return false;
    $old = document($path, $id); if (!$old || ($old['ppt_by'] ?? '') !== $me) return false; $n = $d + $old; $done = (float)($n['done'] ?? 0);
    return $done >= (float)($old['done'] ?? 0) - 1e-6 && (!empty($n['closed']) === !empty($old['closed']) || $done >= (float)($n['qty'] ?? 0) - 1e-6);
}
function insWork(string $path, string $id, string $action, array $d): bool {
    if (!in_array($path, ['installations','dispatches'], true) || !in_array($action, ['set','update'], true)) return false; if (insPpt($path, $id, $action, $d)) return true;
    $w = writeRights(); if ($w === null || !array_intersect(INS_VIEWS, $w)) return false; $own = insOwnOnly(); $old = document($path, $id);
    if ($path === 'installations') { if (!$own) return true; if ($old) return insMine($old);
        $ch = document('dispatches', (string)($d['dispatch_id'] ?? '')) ?? []; $from = !empty($d['from']) ? document('installations', (string)$d['from']) : null; // "from": the rest of an installation of theirs goes to another person
        return insMine(['project_id' => $ch['project_id'] ?? '']) || $from && ($from['dispatch_id'] ?? '') === ($d['dispatch_id'] ?? '') && insMine($from); }
    if ($action !== 'update' || !$old || empty($old['installation']) || array_diff(array_keys($d), ['install_cert','install_date','install_at','install_by','updatedAt'])) return false;
    if (!$own || insMine(['project_id' => $old['project_id'] ?? ''])) return true;
    foreach (query("SELECT body FROM umang_documents WHERE collection_path='installations' AND body LIKE ?", ['%"dispatch_id":"' . $id . '"%'])->fetchAll(PDO::FETCH_COLUMN) as $r) { $r = json_decode($r, true); if (in_array((string)$GLOBALS['user']['id'], [$r['assignee'] ?? '', $r['ppt_by'] ?? ''], true)) return true; }
    return false;
}
function permittedWrite(string $path): bool {
    global $user;
    if (!empty($user['owner'])) return true;
    // Screen permissions determine module write access; all signed-in users may read
    // shared records needed by linked forms. Password hashes are never returned.
    $allowed = $user['allowed_views'] ?? null;
    if (str_starts_with($path, 'masters/')) {
        $master = explode('/', $path)[1];
        if (in_array($master, ['users', 'user-roles'], true)) return canManageUsers(); // owner and active Admin roles manage accounts
        if (($master === 'materials' || $master === 'stores') && is_array($allowed) && array_intersect(['outsource.issue-material','outsource.material-issue','outsource.pay-vendors','outsource.vendor-payments'], $allowed)) return true; // material can be added while issuing
        return $allowed === null || in_array('master:m-' . $master, $allowed, true);
    }
    if ($path === 'access_requests') return false;
    if ($allowed === null) return true;
    $modules = permModules();
    if ($path === 'projects' && (in_array('leads.pending-create-project', $allowed, true) || in_array('quotations.pending-create', $allowed, true))) return true;
    if ($path === 'counters') return count($allowed) > 0;
    if ($path === 'jobs' && in_array('design.pending-jobs', $allowed, true)) return true; // the designer makes the job of the approved designs; see designJobsOnly
    $root = explode('/', $path)[0];
    foreach ($modules[$root] ?? [] as $module) foreach ($allowed as $view) if (str_starts_with($view, $module . '.')) return true;
    return false;
}
// Makes jobs only in Approved Designs Pending Job Creation, and has no screen of Projects: may add a job for approved designs and link designs to a job, nothing else on jobs.
function designJobsOnly(): bool {
    global $user; $a = $user['allowed_views'] ?? null; if (!empty($user['owner']) || !is_array($a)) return false;
    foreach ($a as $v) if (str_starts_with((string)$v, 'projects.')) return false;
    return true;
}
$privateStorage = dirname(__DIR__, 2) . '/config/umang-uploads';
/* The document of a recce can be up to 200 MB (owner, 28/12/2026). A file that is too big for one upload comes in parts, one after the other; a part that is sent again
   is written over itself, so nothing is lost or doubled. The parts wait in a file of their own until the last one is there. All other uploads stay at 20 MB. */
const BIG_UPLOAD = 200 * 1024 * 1024;
if ($action === 'uploadpart') {
    $view = (string)($_POST['view'] ?? ''); mayUpload($view);
    if (($_POST['for'] ?? '') !== 'recce' || !in_array(explode('.', $view)[0], ['recce','leads','projects'], true)) reject('Files can be up to 20 MB.', 413, 'too_large');
    $up = (string)($_POST['up'] ?? ''); $at = filter_var($_POST['at'] ?? '', FILTER_VALIDATE_INT); $size = filter_var($_POST['size'] ?? '', FILTER_VALIDATE_INT); $name = (string)($_POST['name'] ?? '');
    if (!preg_match('/^[a-f0-9]{32}$/', $up) || $at === false || $at < 0 || $size === false || $size < 1) reject('Invalid request.');
    if ($size > BIG_UPLOAD) reject('Files can be up to 200 MB.', 413, 'too_large');
    if (!preg_match('/\.(pdf|jpe?g|png|webp|pptx?|ppsx?|xlsx?|docx?|csv|txt|zip|mp4|hei[cf])$/i', $name)) reject('Use PDF, PPT, Excel, Word, CSV, text, a photo (JPG, PNG, WebP, HEIC), MP4 video or ZIP.', 400, 'unsupported_type');
    $file = $_FILES['file'] ?? null; if (!$file || $file['error'] !== UPLOAD_ERR_OK) reject('Upload failed. Check the hosting upload limit.', 400, 'upload_failed');
    $len = (int)filesize($file['tmp_name']); if ($len < 1 || $at + $len > $size) reject('Invalid request.');
    $id = substr(hash('sha256', $user['id'] . '|' . $up), 0, 32); $dir = $privateStorage . '/parts'; $tmp = $dir . '/' . $id; session_write_close();
    $done = query('SELECT mime,size FROM umang_files WHERE id=?', [$id])->fetch(PDO::FETCH_ASSOC); if ($done) reply(['id' => $id, 'contentType' => $done['mime']]); // the answer to the last part was lost and it came again
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('storage');
    if ($at === 0) foreach (glob($dir . '/*') ?: [] as $old) if (@filemtime($old) < time() - 86400) @unlink($old); // uploads that were given up
    $h = fopen($tmp, 'c+b'); if (!$h || !flock($h, LOCK_EX)) throw new RuntimeException('storage'); chmod($tmp, 0600); $in = fopen($file['tmp_name'], 'rb');
    if ($at > (int)fstat($h)['size']) { fclose($h); if ((int)@filesize($tmp) === 0) @unlink($tmp); reject('The upload was interrupted. Press Save again.', 409, 'upload_restart'); }
    fseek($h, $at); $wrote = @stream_copy_to_stream($in, $h); $ok = fflush($h) && $wrote === $len; fclose($in);
    if (!$ok) { fclose($h); @unlink($tmp); reject('The file could not be stored. The hosting space may be full.', 507, 'storage_full'); }
    $have = (int)fstat($h)['size']; fclose($h);
    if ($at + $len < $size) reply(['at' => $at + $len]);
    if ($have !== $size) { @unlink($tmp); reject('The upload was interrupted. Press Save again.', 409, 'upload_restart'); }
    $mime = uploadType($name, (string)(new finfo(FILEINFO_MIME_TYPE))->file($tmp));
    if ($mime === '') { @unlink($tmp); reject('Use PDF, PPT, Excel, Word, CSV, text, a photo (JPG, PNG, WebP, HEIC), MP4 video or ZIP.', 400, 'unsupported_type'); }
    if (!rename($tmp, $privateStorage . '/' . $id)) throw new RuntimeException('upload');
    try { query('INSERT INTO umang_files(id,name,mime,size,owner_id) VALUES(?,?,?,?,?)', [$id, mbSafeName($name), $mime, $size, $user['id']]); if ($viewAdmin) viewAsNote('umang_files', $id); }
    catch (Throwable $e) { unlink($privateStorage . '/' . $id); throw $e; }
    reply(['id' => $id, 'contentType' => $mime]);
}
if ($action === 'upload') {
    if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) reject('This file is too large. Files can be up to 20 MB.', 413, 'too_large'); // above the limit of the hosting PHP drops everything that was sent
    $view = (string)($_POST['view'] ?? '');
    mayUpload($view);
    $file = $_FILES['file'] ?? null;
    if (!$file || $file['error'] !== UPLOAD_ERR_OK) reject('Upload failed. Check the hosting upload limit.', 400, 'upload_failed');
    $size = filesize($file['tmp_name']);
    if ($size > 20*1024*1024 || $size < 1) reject('Files can be up to 20 MB.', 413, 'too_large');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $mime = uploadType((string)$file['name'], (string)$mime);
    if ($mime === '') reject('Use PDF, PPT, Excel, Word, CSV, text, a photo (JPG, PNG, WebP, HEIC), MP4 video or ZIP.', 400, 'unsupported_type');
    if (!is_dir($privateStorage) && !mkdir($privateStorage, 0700, true)) throw new RuntimeException('storage');
    $id = bin2hex(random_bytes(16));
    if (!move_uploaded_file($file['tmp_name'], $privateStorage . '/' . $id)) throw new RuntimeException('upload');
    chmod($privateStorage . '/' . $id, 0600);
    try { query('INSERT INTO umang_files(id,name,mime,size,owner_id) VALUES(?,?,?,?,?)', [$id, mbSafeName((string)$file['name']), $mime, $size, $user['id']]); if ($viewAdmin) viewAsNote('umang_files', $id); }
    catch (Throwable $e) { unlink($privateStorage . '/' . $id); throw $e; }
    reply(['id' => $id, 'contentType' => $mime]);
}
function mayUpload(string $view): void {
    global $user;
    $allowed = $user['allowed_views'] ?? null;
    $sec = explode('.', $view)[0]; $may = writeRights(); // a form can also be opened from another screen of the section, for example Edit in Designs In Progress
    if (empty($user['owner']) && ($view === '' || ($allowed !== null && !in_array($view, $allowed, true) && !($may === null || array_filter($may, fn($k) => explode('.', (string)$k)[0] === $sec || str_starts_with((string)$k, 'leads.') && in_array($sec, ['recce','design','quotations'], true) || str_starts_with((string)$k, 'projects.') && in_array($sec, ['recce','design','quotations','requisition'], true)))))) reject('You do not have permission to upload here.', 403);
}
/* Office files, CSV, text, video and ZIP are accepted by their name only when their content is of that kind; web pages and programs never. */
function uploadType(string $name, string $found): string {
    if (in_array($found, ['application/pdf','image/jpeg','image/png','image/webp','image/gif','image/bmp','image/tiff','image/avif'], true)) return $found;
    if ($found === 'image/x-ms-bmp') return 'image/bmp';
    $ole = ['application/CDFV2','application/x-ole-storage','application/octet-stream'];
    $ooxml = ['application/zip','application/octet-stream'];
    $types = [
        'ppt' => ['application/vnd.ms-powerpoint', $ole], 'pps' => ['application/vnd.ms-powerpoint', $ole],
        'xls' => ['application/vnd.ms-excel', $ole], 'doc' => ['application/msword', $ole],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', $ooxml], 'ppsx' => ['application/vnd.openxmlformats-officedocument.presentationml.slideshow', $ooxml],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $ooxml], 'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', $ooxml],
        'csv' => ['text/csv', ['text/plain','text/csv','application/csv']], 'txt' => ['text/plain', ['text/plain']],
        'zip' => ['application/zip', ['application/zip','application/x-zip-compressed']], 'mp4' => ['video/mp4', ['video/mp4']],
        'heic' => ['image/heic', ['image/heic','image/heif','application/octet-stream']], 'heif' => ['image/heif', ['image/heic','image/heif','application/octet-stream']],
        'avif' => ['image/avif', ['image/heif','application/octet-stream']],
    ];
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION)); if (!isset($types[$ext])) return '';
    [$type, $ok] = $types[$ext];
    $family = ['ppt' => 'ms-powerpoint', 'pps' => 'ms-powerpoint', 'xls' => 'ms-excel', 'doc' => 'msword', 'pptx' => 'presentationml', 'ppsx' => 'presentationml', 'xlsx' => 'spreadsheetml', 'docx' => 'wordprocessingml'][$ext] ?? null;
    return in_array($found, $ok, true) || ($family && str_contains($found, $family)) ? $type : '';
}
function mbSafeName(string $name): string { return substr(preg_replace('/[^\x20-\x7e]/', '_', basename($name)), 0, 240); }
if ($action === 'blob') {
    $id = (string)($_GET['id'] ?? ''); if (!preg_match('/^[a-f0-9]{32}$/', $id)) reject('File not found.', 404);
    $file = query('SELECT * FROM umang_files WHERE id=?', [$id])->fetch(PDO::FETCH_ASSOC);
    if (!$file || !is_file($privateStorage . '/' . $id)) reject('File not found.', 404);
    header('Content-Type: ' . $file['mime']); header('Content-Length: ' . $file['size']);
    header('Content-Disposition: ' . (preg_match('#^(application/pdf|image/(jpeg|png|webp|gif|bmp|avif)|video/mp4)$#', (string)$file['mime']) ? 'inline' : 'attachment') . '; filename="' . addcslashes($file['name'], '"\\') . '"');
    header("Content-Security-Policy: sandbox"); header("X-Content-Type-Options: nosniff"); session_write_close(); @set_time_limit(0); readfile($privateStorage . '/' . $id); exit;
}
$masters = ['firm','customers','vendors','customer-category','customer-subcategory','state','city','lead-category','lead-subcategory','lead-sources','lost-reasons','complaint-types','send-mode','users','user-roles','designation','user-document-types','items','uom','gst','machines','job-steps','part-names','materials','stores','delivery-modes','transporters','vehicles'];
$collections = ['leads','quotations','quote_followups','projects','recce','recce_updates','designs','design_updates','jobs','job_templates','job_assign','qc','dispatches','installations','wastage','invoices','payments','proformas','receipts','receipt_allocations','client_openings','credit_notes','sales_returns','bill_waivers','complaints','complaint_updates','counters','access_requests','work_orders','work_order_versions','material_requisitions','app_settings','vendor_payments','vendor_allocations','vendor_refunds','finance_events','vendor_openings','vendor_materials','project_rates'];
function validPath(string $p): bool {
    global $collections, $masters;
    return in_array($p, $collections, true) || (preg_match('#^masters/([a-z-]+)/rows$#', $p, $m) && in_array($m[1], $masters, true)) || (bool)preg_match('#^leads/[a-zA-Z0-9_-]{1,96}/followups$#', $p);
}
function shapeDoc(string $p, array $body): array {
    global $user;
    // A person who is not an Admin gets no role of other users, only the mark who is an Admin: the Checker box of a quotation offers only them (owner, 26/12/2026).
    if ($p === 'masters/users/rows') { $body = safeUser($body); if (!canManageUsers()) { $admin = in_array((string)($body['role_id'] ?? ''), adminRoles(), true); $body = array_intersect_key($body, array_flip(['name','status','designation_id','signature'])); if ($admin) $body['is_admin'] = true; } }
    return $body;
}
define('UMANG_VENDOR_FINANCE', true);
require_once __DIR__ . '/vendor-finance.php';
// One-time load of the company's stores into the Store master (firm matched by name).
function seedStores(): void {
    if (query("SELECT 1 FROM umang_documents WHERE collection_path='_migrations' AND id='stores-v1'")->fetchColumn()) return;
    $firms = [];
    foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='masters/firm/rows'")->fetchAll(PDO::FETCH_ASSOC) as $r) { $b = json_decode($r['body'], true); $firms[strtolower(trim((string)($b['name'] ?? '')))] = $r['id']; }
    $have = [];
    foreach (query("SELECT body FROM umang_documents WHERE collection_path='masters/stores/rows'")->fetchAll(PDO::FETCH_ASSOC) as $r) { $b = json_decode($r['body'], true); $have[strtolower(trim((string)($b['name'] ?? '')))] = 1; }
    $list = [['Umang Communications Pvt Ltd','1ST FLOOR UC-1','ADAAGUDAM'],['Umang Communications Pvt Ltd Unit 2','1ST FLOOR UC-2','BISHNUPUR'],['Umang Communications Pvt Ltd Unit 2','2nd Floor MEZZANINE UC-2','BISHNUPUR'],['Umang Communications Pvt Ltd Unit 2','DHOPOLIA GODOWN UC-2','JYOTIKUCHI'],['JB Communications','GROUND FLOOR JB','REHABARI'],['Umang Communications Pvt Ltd','GROUND FLOOR UC-1','ADAGUDAM'],['Umang Communications Pvt Ltd Unit 2','GROUND FLOOR UC-2','BISHNUPUR'],['Umang Communications Pvt Ltd Unit 2','LASER ROOM UC-2','BISHNUPUR'],['Umang Communications Pvt Ltd Unit 2','PRINTING ROOM UC-2','BISHNUPUR'],['Umang Communications Pvt Ltd Unit 2','ROOF UC-2','BISHNUPUR']];
    $t = gmdate('Y-m-d\TH:i:s\Z');
    txBegin();
    foreach ($list as [$firm, $name, $loc]) {
        if (isset($have[strtolower($name)])) continue;
        $body = ['name' => $name, 'firm_id' => $firms[strtolower($firm)] ?? '', 'location' => $loc, 'status' => 'Active', 'createdAt' => $t, 'updatedAt' => $t];
        if ($body['firm_id'] === '') $body['firm_name'] = $firm;
        query('INSERT INTO umang_documents(collection_path,id,body) VALUES(?,?,?)', ['masters/stores/rows', bin2hex(random_bytes(16)), json_encode($body, JSON_UNESCAPED_UNICODE)]);
    }
    query("INSERT INTO umang_documents(collection_path,id,body) VALUES('_migrations','stores-v1','{}')");
    txCommit();
}
// Once only: projects made before the server wrote the link get their number on the quotation.
if ($user && !document('_migrations', 'quotation-link-v1')) {
    txBegin();
    try {
        foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='projects'")->fetchAll(PDO::FETCH_ASSOC) as $r) { $p = json_decode($r['body'], true); if (!empty($p['quotation_id']) && ($p['status'] ?? '') !== 'Canceled') linkQuotation($r['id'], $p); }
        query('INSERT IGNORE INTO umang_documents(collection_path,id,body) VALUES(?,?,?)', ['_migrations', 'quotation-link-v1', '{}']); txCommit();
    } catch (Throwable $e) { txRollback(); error_log('Umang quotation link: ' . get_class($e)); }
}
// Once only: recce deleted earlier kept a copy; now nothing against them is kept.
if ($user && !document('_migrations', 'recce-purge-v1')) {
    txBegin();
    try {
        foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='deleted_records'")->fetchAll(PDO::FETCH_ASSOC) as $d) {
            $b = json_decode($d['body'], true); if (($b['path'] ?? '') !== 'recce') continue;
            $more = []; foreach ((array)($b['children'] ?? []) as $k) array_push($more, $k['body']['ppt_doc'] ?? null, $k['body']['ppt_doc2'] ?? null);
            if (!document('recce', (string)$b['id'])) purgeRecce((string)$b['id'], (array)($b['body'] ?? []), $more);
            query("DELETE FROM umang_documents WHERE collection_path='deleted_records' AND id=?", [$d['id']]);
        }
        query("INSERT INTO umang_documents(collection_path,id,body) VALUES('_migrations','recce-purge-v1','{}')"); txCommit(); purgeFilesNow();
    } catch (Throwable $e) { txRollback(); error_log('Umang recce purge: ' . get_class($e)); }
}
// Once only: one serial of quotation numbers for all firms (see quote_numbers.php).
require_once __DIR__ . '/quote_numbers.php';
if ($user && !document('_migrations', 'quote-serial-v1')) {
    txBegin();
    try {
        if (!document('_migrations', 'quote-serial-v1')) {
            query("INSERT INTO umang_documents(collection_path,id,body) VALUES('_migrations','quote-serial-v1','{}')"); $done = quoteSerialOnce(dirname(__DIR__, 2) . '/config');
            query('UPDATE umang_documents SET body=? WHERE collection_path=? AND id=?', [json_encode($done, JSON_UNESCAPED_UNICODE), '_migrations', 'quote-serial-v1']);
        }
        txCommit();
    } catch (Throwable $e) { txRollback(); error_log('Umang quotation numbers: ' . get_class($e) . ' ' . $e->getMessage()); }
}
// Once only: Part Names becomes the one item list (see part_names.php).
if ($user && !document('_migrations', 'part-names-v1')) {
    require_once __DIR__ . '/part_names.php'; txBegin();
    try { if (!document('_migrations', 'part-names-v1')) { query("INSERT INTO umang_documents(collection_path,id,body) VALUES('_migrations','part-names-v1','{}')"); partNamesOnce(); } txCommit(); }
    catch (Throwable $e) { txRollback(); error_log('Umang part names: ' . get_class($e)); }
}
// Once only: the rights of the Installation screens move from Recce to the section Installation (see insMoved).
if ($user && !document('_migrations', 'installation-section-v1')) {
    txBegin();
    try {
        if (!document('_migrations', 'installation-section-v1')) {
            foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='masters/users/rows'")->fetchAll(PDO::FETCH_ASSOC) as $r) { $b = json_decode($r['body'], true); $n = insMoved($b, true); if ($n !== $b) query('UPDATE umang_documents SET body=? WHERE collection_path=? AND id=?', [json_encode($n, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'masters/users/rows', $r['id']]); }
            query("INSERT INTO umang_documents(collection_path,id,body) VALUES('_migrations','installation-section-v1','{}')");
        }
        txCommit(); $user = insMoved($user, true);
    } catch (Throwable $e) { txRollback(); error_log('Umang installation section: ' . get_class($e)); }
}
require __DIR__ . '/migrate.php';
require __DIR__ . '/messaging.php';
require __DIR__ . '/part.php'; // User Role Employee: only their own part
require __DIR__ . '/ims_projects.php'; // a project made here is made in the Inventory system too
require __DIR__ . '/ims_users.php'; // and so is a user
require __DIR__ . '/ims.php';
require __DIR__ . '/design_jobs.php'; // jobs from approved designs, their rates, assigning many tasks
require __DIR__ . '/proforma.php';
require __DIR__ . '/receipts.php';
require __DIR__ . '/credits.php';
require __DIR__ . '/delivery_edit.php'; // edit of a saved delivery challan
// Once only: the challans that are on a proforma already get its number (owner, 29/12/2026, Delivery Master).
if ($user && !document('_migrations', 'delivery-pf-v1')) {
    txBegin();
    try { if (!document('_migrations', 'delivery-pf-v1')) { query("INSERT INTO umang_documents(collection_path,id,body) VALUES('_migrations','delivery-pf-v1','{}')"); dcMarkOnce(); } txCommit(); }
    catch (Throwable $e) { txRollback(); error_log('Umang delivery proformas: ' . get_class($e) . ' ' . $e->getMessage()); }
}
// Once only for each number: a job is deleted with everything against it, on the owner's word (26/12/2026: "Delete only job 10"; 30/12/2026: "job number 9 delete", its two items were made again as Jobs 20 and 21). See job_delete.php.
foreach (['job-delete-10-v1' => '26/27 - 10', 'job-delete-9-v1' => '26/27 - 9'] as $once => $jobNo) if ($user && !document('_migrations', $once)) {
    require_once __DIR__ . '/job_delete.php'; txBegin();
    try {
        if (!document('_migrations', $once)) {
            query("INSERT INTO umang_documents(collection_path,id,body) VALUES('_migrations',?,'{}')", [$once]); $done = jobDeleteOnce($jobNo, dirname(__DIR__, 2) . '/config');
            query('UPDATE umang_documents SET body=? WHERE collection_path=? AND id=?', [json_encode($done, JSON_UNESCAPED_UNICODE), '_migrations', $once]);
        }
        txCommit();
    } catch (Throwable $e) { txRollback(); error_log('Umang job delete: ' . get_class($e) . ' ' . $e->getMessage()); }
}
// Once only: one Work Order that was made by mistake is deleted completely, on the owner's word (28/12/2026: "1 number wo delete completely"). See wo_delete.php.
if ($user && !document('_migrations', 'wo-delete-1-v1')) {
    require_once __DIR__ . '/wo_delete.php'; txBegin();
    try {
        if (!document('_migrations', 'wo-delete-1-v1')) {
            query("INSERT INTO umang_documents(collection_path,id,body) VALUES('_migrations','wo-delete-1-v1','{}')"); $done = woDeleteOnce('WO-26/27-00001', dirname(__DIR__, 2) . '/config');
            query('UPDATE umang_documents SET body=? WHERE collection_path=? AND id=?', [json_encode($done, JSON_UNESCAPED_UNICODE), '_migrations', 'wo-delete-1-v1']);
        }
        txCommit();
    } catch (Throwable $e) { txRollback(); error_log('Umang Work Order delete: ' . get_class($e) . ' ' . $e->getMessage()); }
}
// Once only: the work of one project starts again, on the owner's word (28/12/2026: "Delete the dispatch, quality check and assign entries of Project 26-27/6 and make it live"). See project_reset.php.
if ($user && !document('_migrations', 'project-reset-6-v1')) {
    require_once __DIR__ . '/project_reset.php'; txBegin();
    try {
        if (!document('_migrations', 'project-reset-6-v1')) {
            query("INSERT INTO umang_documents(collection_path,id,body) VALUES('_migrations','project-reset-6-v1','{}')"); $done = projectResetOnce('26-27/6', dirname(__DIR__, 2) . '/config');
            query('UPDATE umang_documents SET body=? WHERE collection_path=? AND id=?', [json_encode($done, JSON_UNESCAPED_UNICODE), '_migrations', 'project-reset-6-v1']);
        }
        txCommit();
    } catch (Throwable $e) { txRollback(); error_log('Umang project reset: ' . get_class($e) . ' ' . $e->getMessage()); }
}
// Once only: two designs given before designs had item names are deleted, on the owner's word (29/12/2026: "Delete designs DSN-26-27/1 and DSN-26-27/6 and make it live"). See design_delete.php.
if ($user && !document('_migrations', 'design-delete-1-6-v1')) {
    require_once __DIR__ . '/design_delete.php'; txBegin();
    try {
        if (!document('_migrations', 'design-delete-1-6-v1')) {
            query("INSERT INTO umang_documents(collection_path,id,body) VALUES('_migrations','design-delete-1-6-v1','{}')"); $done = designDeleteOnce(['DSN-26-27/1', 'DSN-26-27/6'], dirname(__DIR__, 2) . '/config');
            query('UPDATE umang_documents SET body=? WHERE collection_path=? AND id=?', [json_encode($done, JSON_UNESCAPED_UNICODE), '_migrations', 'design-delete-1-6-v1']);
        }
        txCommit();
    } catch (Throwable $e) { txRollback(); error_log('Umang design delete: ' . get_class($e) . ' ' . $e->getMessage()); }
}
// Once only: a wrong first name of a user is put right (owner, 26/12/2026). Everything that names the user goes by the id, so nothing else changes.
if ($user && !document('_migrations', 'user-name-v1')) {
    txBegin();
    try {
        if (!document('_migrations', 'user-name-v1')) {
            $us = []; foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='masters/users/rows'")->fetchAll(PDO::FETCH_ASSOC) as $r) $us[(string)$r['id']] = json_decode($r['body'], true) ?: [];
            $nameOf = fn($u) => strtolower(preg_replace('/\s+/', ' ', trim((string)($u['name'] ?? '')))); $hit = array_keys(array_filter($us, fn($u) => $nameOf($u) === 'vikash jain')); $there = array_filter($us, fn($u) => $nameOf($u) === 'bikash jain'); $did = '';
            if (count($hit) === 1 && !$there) { $did = (string)$hit[0]; query('UPDATE umang_documents SET body=? WHERE collection_path=? AND id=?', [json_encode(array_merge($us[$did], ['name' => 'Bikash Jain']), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'masters/users/rows', $did]); }
            query("INSERT INTO umang_documents(collection_path,id,body) VALUES('_migrations','user-name-v1',?)", [json_encode(['at' => gmdate('c'), 'user' => $did])]);
        }
        txCommit();
    } catch (Throwable $e) { txRollback(); error_log('Umang user name: ' . get_class($e)); }
}
// Once only: the older jobs lose their link to the quotation (see djUnlink in design_jobs.php).
if ($user && !document('_migrations', 'old-job-link-v1')) {
    txBegin();
    try {
        if (!document('_migrations', 'old-job-link-v1')) {
            query("INSERT INTO umang_documents(collection_path,id,body) VALUES('_migrations','old-job-link-v1','{}')"); $done = djUnlinkOnce(dirname(__DIR__, 2) . '/config');
            query('UPDATE umang_documents SET body=? WHERE collection_path=? AND id=?', [json_encode($done, JSON_UNESCAPED_UNICODE), '_migrations', 'old-job-link-v1']);
        }
        txCommit();
    } catch (Throwable $e) { txRollback(); error_log('Umang old jobs: ' . get_class($e) . ' ' . $e->getMessage()); }
}
function seedLostReasons(): void {
    if (query("SELECT 1 FROM umang_documents WHERE collection_path='_migrations' AND id='lost-reasons-v1'")->fetchColumn()) return;
    $have = [];
    foreach (query("SELECT body FROM umang_documents WHERE collection_path='masters/lost-reasons/rows'")->fetchAll(PDO::FETCH_ASSOC) as $r) { $b = json_decode($r['body'], true); $have[strtolower(trim((string)($b['name'] ?? '')))] = 1; }
    $t = gmdate('Y-m-d\TH:i:s\Z');
    txBegin();
    foreach (['Price too high','Went with a competitor','Project postponed','Budget not approved','No response from client','Requirement changed','Delivery time not acceptable','Other'] as $name) {
        if (isset($have[strtolower($name)])) continue;
        query('INSERT INTO umang_documents(collection_path,id,body) VALUES(?,?,?)', ['masters/lost-reasons/rows', bin2hex(random_bytes(16)), json_encode(['name' => $name, 'status' => 'Active', 'createdAt' => $t, 'updatedAt' => $t], JSON_UNESCAPED_UNICODE)]);
    }
    query("INSERT INTO umang_documents(collection_path,id,body) VALUES('_migrations','lost-reasons-v1','{}')");
    txCommit();
}
function seedJobSteps(): void {
    if (query("SELECT 1 FROM umang_documents WHERE collection_path='_migrations' AND id='job-steps-v1'")->fetchColumn()) return;
    $t = gmdate('Y-m-d\TH:i:s\Z');
    txBegin();
    if (!query("SELECT 1 FROM umang_documents WHERE collection_path='masters/job-steps/rows' LIMIT 1")->fetchColumn()) foreach (['Printing','Laser','Fabrication','Cutting'] as $i => $name)
        query('INSERT INTO umang_documents(collection_path,id,body) VALUES(?,?,?)', ['masters/job-steps/rows', 'step-' . stepSlug($name), json_encode(['name' => $name, 'order' => ($i + 1) * 10, 'status' => 'Active', 'createdAt' => $t, 'updatedAt' => $t], JSON_UNESCAPED_UNICODE)]);
    query("INSERT INTO umang_documents(collection_path,id,body) VALUES('_migrations','job-steps-v1','{}')");
    txCommit();
}
// Once only: three steps that were added with the Steps master but not asked for. One that is already used stays, inactive.
function dropExtraSteps(): void {
    if (document('_migrations', 'job-steps-v2')) return;
    txBegin();
    foreach (['Lamination', 'Painting', 'LED Wiring'] as $name) {
        $id = 'step-' . stepSlug($name); $s = document('masters/job-steps/rows', $id, true); if (!$s) continue;
        if (query("SELECT 1 FROM umang_documents WHERE collection_path IN ('jobs','job_templates','job_assign') AND body LIKE ? LIMIT 1", ['%"' . $name . '"%'])->fetchColumn()) { $s['status'] = 'Inactive'; query('INSERT INTO umang_documents(collection_path,id,body) VALUES(?,?,?) ON DUPLICATE KEY UPDATE body=VALUES(body)', ['masters/job-steps/rows', $id, json_encode($s, JSON_UNESCAPED_UNICODE)]); }
        else query("DELETE FROM umang_documents WHERE collection_path='masters/job-steps/rows' AND id=?", [$id]);
    }
    query("INSERT INTO umang_documents(collection_path,id,body) VALUES('_migrations','job-steps-v2','{}')");
    txCommit();
}
if ($user) { try { seedJobSteps(); dropExtraSteps(); } catch (Throwable $e) { if (function_exists('txRollback')) { try { txRollback(); } catch (Throwable $e2) {} } } }
function seedComplaintTypes(): void {
    if (query("SELECT 1 FROM umang_documents WHERE collection_path='_migrations' AND id='complaint-types-v1'")->fetchColumn()) return;
    $have = [];
    foreach (query("SELECT body FROM umang_documents WHERE collection_path='masters/complaint-types/rows'")->fetchAll(PDO::FETCH_ASSOC) as $r) { $b = json_decode($r['body'], true); $have[strtolower(trim((string)($b['name'] ?? '')))] = 1; }
    $t = gmdate('Y-m-d\TH:i:s\Z');
    txBegin();
    foreach (['Installation','Print quality','Damage in transit','Electrical / lighting','Wrong size or design','Material quality','Delay','Other'] as $name) {
        if (isset($have[strtolower($name)])) continue;
        query('INSERT INTO umang_documents(collection_path,id,body) VALUES(?,?,?)', ['masters/complaint-types/rows', bin2hex(random_bytes(16)), json_encode(['name' => $name, 'status' => 'Active', 'createdAt' => $t, 'updatedAt' => $t], JSON_UNESCAPED_UNICODE)]);
    }
    query("INSERT INTO umang_documents(collection_path,id,body) VALUES('_migrations','complaint-types-v1','{}')");
    txCommit();
}
if ($user) { try { seedComplaintTypes(); } catch (Throwable $e) { if (function_exists('txRollback')) { try { txRollback(); } catch (Throwable $e2) {} } } }
if ($user) { try { seedLostReasons(); } catch (Throwable $e) { if (function_exists('txRollback')) { try { txRollback(); } catch (Throwable $e2) {} } } }
if ($user) { try { seedStores(); } catch (Throwable $e) { if (function_exists('txRollback')) { try { txRollback(); } catch (Throwable $e2) {} } } }
// One request (one connection, one query) returns several collections; keeps hosting connection limits low.
if ($action === 'batch') {
    $origPaths = array_values(array_filter(explode(',', (string)($_GET['paths'] ?? '')), 'validPath'));
    $paths = array_values(array_unique($origPaths));
    if (count($paths) > 80) reject('Too many collections.');
    // vers: the token the device holds for each list, in the same order as paths ("shape:position").
    $known = explode(',', (string)($_GET['vers'] ?? ''));
    $cur = (int)query('SELECT COALESCE(MAX(seq),0) FROM umang_changes')->fetchColumn();
    $pruned = (int)(query("SELECT v FROM umang_versions WHERE path='#pruned'")->fetchColumn() ?: 0);
    // MySQL can finish an earlier save after a later one, so look back a little; repeats are harmless.
    $back = lite() ? 0 : 25;
    // An Employee's lists of records come from part.php; masters and settings follow the usual way below.
    $partLists = $partVers = [];
    if (in_array('project_rates', $paths, true) && !djRatesRight() && !partUser()) { $partLists['project_rates'] = []; $partVers['project_rates'] = ''; $paths = array_values(array_diff($paths, ['project_rates'])); } // rates are not for designers
    if (partUser()) {
        $tokens = []; foreach ($origPaths as $i => $p) $tokens[$p] ??= $known[$i] ?? '';
        $limited = array_values(array_intersect($paths, djRatesRight() ? PART_PATHS : array_merge(PART_PATHS, ['project_rates']))); if ($limited) { [$pl, $pv] = partBatch($limited, $tokens, $cur); $partLists += $pl; $partVers += $pv; }
        foreach ($paths as $p) if (($lead = partLeadOf($p)) !== null && (partFind('leads', $lead)['_p'] ?? (partFind('leads', $lead) ? 0 : 9)) > 1) { $partLists[$p] = []; $partVers[$p] = ''; }
        $paths = array_values(array_diff($paths, array_keys($partVers)));
    }
    $since = []; foreach ($paths as $i => $p) { $t = $known[array_search($p, $origPaths, true)] ?? ''; if (preg_match('/^(m|v[0-9a-f]*):(\d+)$/', $t, $m) && $m[1] === changeShape($p) && (int)$m[2] >= $pruned && (int)$m[2] <= $cur) $since[$p] = max(0, (int)$m[2] - $back); }
    $full = array_values(array_diff($paths, array_keys($since))); $delta = []; $changed = [];
    if ($since) {
        $low = min($since); $dp = array_keys($since);
        $st = query('SELECT seq,path,id FROM umang_changes WHERE seq>? AND path IN (' . implode(',', array_fill(0, count($dp) + 1, '?')) . ') ORDER BY seq LIMIT 4001', array_merge([$low], $dp, ['*']));
        $log = $st->fetchAll(PDO::FETCH_ASSOC);
        if (count($log) > 4000) { $full = $paths; $since = []; }
        foreach ($log as $r) {
            if ($r['path'] === '*') { foreach ($since as $p => $t) if ((int)$r['seq'] > $t) $changed[$p]['*'] = true; continue; }
            if (isset($since[$r['path']]) && (int)$r['seq'] > $since[$r['path']]) $changed[$r['path']][$r['id']] = true;
        }
        foreach ($since as $p => $t) {
            if (!isset($changed[$p])) continue;
            if (isset($changed[$p]['*']) || count($changed[$p]) > 1500) { $full[] = $p; continue; }
            $delta[$p] = array_keys($changed[$p]);
        }
    }
    $lists = []; foreach ($full as $p) $lists[$p] = [];
    if ($full) {
        $rows = query('SELECT collection_path,id,body FROM umang_documents WHERE collection_path IN (' . implode(',', array_fill(0, count($full), '?')) . ') ORDER BY collection_path,id', $full)->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) $lists[$row['collection_path']][] = ['id' => $row['id'], 'data' => shapeDoc($row['collection_path'], json_decode($row['body'], true, 64, JSON_THROW_ON_ERROR))];
    }
    $deltas = [];
    foreach ($delta as $p => $ids) {
        $got = [];
        foreach (array_chunk($ids, 400) as $chunk) foreach (query('SELECT id,body FROM umang_documents WHERE collection_path=? AND id IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')', array_merge([$p], $chunk))->fetchAll(PDO::FETCH_ASSOC) as $row) $got[$row['id']] = ['id' => $row['id'], 'data' => shapeDoc($p, json_decode($row['body'], true, 64, JSON_THROW_ON_ERROR))];
        $deltas[$p] = ['rows' => array_values($got), 'del' => array_values(array_diff($ids, array_keys($got)))];
    }
    $vers = []; foreach ($paths as $p) $vers[$p] = changeShape($p) . ':' . $cur;
    // Keep the change log small: old entries are dropped now and then; devices that fell further behind reload in full.
    if ($cur > 300000 && random_int(1, 200) === 1) { $cut = $cur - 200000; query('DELETE FROM umang_changes WHERE seq<=?', [$cut]); db()->prepare(lite() ? "INSERT INTO umang_versions(path,v) VALUES('#pruned',?) ON CONFLICT(path) DO UPDATE SET v=excluded.v" : "INSERT INTO umang_versions(path,v) VALUES('#pruned',?) ON DUPLICATE KEY UPDATE v=VALUES(v)")->execute([$cut]); }
    reply(['lists' => (object)($lists + $partLists), 'delta' => (object)$deltas, 'vers' => (object)($vers + $partVers), 'part' => partUser()]);
}
$path = (string)($input['path'] ?? $_GET['path'] ?? '');
if (!validPath($path)) reject('Unknown collection.');
$id = (string)($input['id'] ?? $_GET['id'] ?? '');
if ($action !== 'list' && !preg_match('/^[a-zA-Z0-9_-]{1,96}$/', $id)) reject('Invalid record ID.');
if ($path === 'project_rates' && in_array($action, ['list', 'get'], true) && !djRatesRight()) { $mine = djRatesOwn(); reply($action === 'list' ? ['docs' => partRows($mine)] : ['id' => $id, 'exists' => isset($mine[$id]), 'data' => $mine[$id] ?? null]); }
if ($action === 'list') {
    if (partUser() && in_array($path, PART_PATHS, true)) reply(['docs' => partRows(partScope()[$path])]);
    if (partUser() && ($lead = partLeadOf($path)) !== null && (partFind('leads', $lead)['_p'] ?? (partFind('leads', $lead) ? 0 : 9)) > 1) reply(['docs' => []]);
    $rows = query('SELECT id,body FROM umang_documents WHERE collection_path=? ORDER BY id', [$path])->fetchAll(PDO::FETCH_ASSOC);
    $out = []; foreach ($rows as $row) { $body = json_decode($row['body'], true, 64, JSON_THROW_ON_ERROR); $out[] = ['id' => $row['id'], 'data' => shapeDoc($path, $body)]; }
    reply(['docs' => $out]);
}
if ($action === 'get') {
    if (partUser() && in_array($path, PART_PATHS, true)) { $body = partFind($path, $id); reply(['id' => $id, 'exists' => $body !== null, 'data' => $body]); }
    if (partUser() && ($lead = partLeadOf($path)) !== null && (partFind('leads', $lead)['_p'] ?? (partFind('leads', $lead) ? 0 : 9)) > 1) reply(['id' => $id, 'exists' => false, 'data' => null]);
    if (partUser() && $path === 'counters') { $body = partCounter($id, document($path, $id)); reply(['id' => $id, 'exists' => $body !== null, 'data' => $body]); }
    $body = document($path, $id); if ($body) $body = shapeDoc($path, $body);
    reply(['id' => $id, 'exists' => $body !== null, 'data' => $body]);
}
if (in_array($path, ['message_log','message_queue','message_runs'], true)) reject('Messages are written by the server only.', 403);
if (in_array($path, ['work_orders','work_order_versions','vendor_payments','vendor_allocations','vendor_refunds','finance_events','vendor_openings','vendor_materials'], true)) reject('Use the transactional vendor finance actions to change these records.', 403);
if (in_array($path, ['receipts','receipt_allocations','client_openings','credit_notes','sales_returns','bill_waivers'], true)) reject('This is recorded only from its own page, such as Add Receipt or Credit Notes.', 403);
if ($path === 'app_settings' && ($id === 'material' || (($input['data']['key'] ?? '') === 'material'))) reject('Change the material margin from Outsource, Material Settings.', 403);
$designerItem = $path === 'masters/part-names/rows' && $action === 'set' && designerNewItem($id, (array)($input['data'] ?? []));
$jobWork = djWork($path, $id, $action, (array)($input['data'] ?? [])); // the Designer of a job in the form Edit Job
$recceWork = $jobWork || recceWork($path, $id, $action, (array)($input['data'] ?? [])) || sideWrite($path, $id, $action, (array)($input['data'] ?? [])) || insWork($path, $id, $action, (array)($input['data'] ?? []));
if (!empty($user['viewing']) && in_array($path, ['masters/users/rows', 'masters/user-roles/rows'], true)) reject('Users, passwords and rights can be changed only in your own view.', 403, 'view_only');
if (!permittedWrite($path) && !$designerItem && !$recceWork) reject('You do not have permission to save here. Contact the administrator.', 403);
if ($action !== 'acquire' && !$designerItem && !$recceWork && !permitsChange($path, document($path, $id))) reject('You may only view here. Ask the administrator for the right to add or change.', 403);
// An entry of Recce Worked also changes its recce. Both or none: without the right on the recce the entry is refused too, so none is left behind.
if ($path === 'recce_updates' && $action === 'set' && !$recceWork && ($rc = document('recce', (string)($input['data']['recce_id'] ?? ''))) && !permitsChange('recce', $rc)) reject('You may only view here. Ask the administrator for the right to add or change.', 403);
if (!in_array($action, ['acquire','set','update','delete'], true)) reject('Unknown action.');
// An Employee can't change a record that is not in their part, and never deletes one of which they know only the number.
if (partUser() && in_array($path, PART_PATHS, true) && $action !== 'acquire' && document($path, $id) !== null) { $seen = partFind($path, $id); if (!$seen || (($seen['_p'] ?? 0) === 3 && $action !== 'update')) reject('This record is not in your part. Contact the administrator.', 403); }
// The status of the designs in a design is changed through an entry (designStep), so that design must be in their part too.
if ($path === 'design_updates' && $action === 'set' && isset($input['data']['lines']) && partUser() && !partFind('designs', (string)($input['data']['design_id'] ?? ''))) reject('This design is not in your part. Contact the administrator.', 403);
// A quotation that was sent without its prices is never saved by that person: the prices would be lost. The same for a project sent in its short form.
if (partUser() && in_array($path, ['quotations','projects'], true) && $action !== 'acquire' && !empty((partFind($path, $id) ?? [])['_np'])) reject('This ' . ($path === 'projects' ? 'project' : 'quotation') . ' is not in your part. Contact the administrator.', 403);
if ($path === 'jobs' && in_array($action, ['set','update','delete'], true) && !$jobWork && designJobsOnly() && document($path, $id) !== null && ($action !== 'update' || array_diff(array_keys((array)($input['data'] ?? [])), ['design_lines','designer','updatedAt']))) reject('You can only link approved designs to this job.', 403);
if (is_array($input['data'] ?? null)) unset($input['data']['_p'], $input['data']['_np'], $input['data']['_nq'], $input['data']['_qs']);
if ($action === 'acquire') {
    if ($path !== 'counters') reject('Only counters support leases.');
    $holder = hash('sha256', session_id() . ':' . (string)($input['holder'] ?? ''));
    $key = $path . '/' . $id; $now = microtime(true);
    query('INSERT IGNORE INTO umang_leases(lease_key,holder,expires_at) VALUES(?,?,0)', [$key, '']);
    txBegin();
    $lease = query('SELECT holder,expires_at FROM umang_leases WHERE lease_key=? FOR UPDATE', [$key])->fetch(PDO::FETCH_ASSOC);
    $acquired = (float)$lease['expires_at'] < $now || hash_equals($lease['holder'], $holder);
    if ($acquired) query('UPDATE umang_leases SET holder=?,expires_at=? WHERE lease_key=?', [$holder, $now+8, $key]);
    txCommit(); reply(['acquired' => $acquired]);
}
function businessError(string $message): void { txRollback(); reject($message, 400, 'validation_failed'); }
function hasReference(mixed $value, string $id): bool {
    if (is_array($value)) { foreach ($value as $item) if (hasReference($item, $id)) return true; return false; }
    return is_string($value) && ($value === $id || str_starts_with($value, $id . ':'));
}
function validateOperations(string $path, string $id, array &$body, ?array $old): void {
    global $user;
    if ($path === 'projects' && empty($user['owner']) && is_array($user['allowed_views'] ?? null)) {
        $hasProjects = false;
        foreach ($user['allowed_views'] as $view) if (str_starts_with($view, 'projects.')) $hasProjects = true;
        if (!$hasProjects && ($old || empty($body['quotation_id']))) businessError('This permission allows creating projects from successful quotations only.');
    }
    // Exactly 10 digits. Only a number that is new or changed is checked, so other work on an old record never stops.
    foreach (['recce'=>['site_contact','Site Contact'],'projects'=>['sheet_contact_number','Contact Number'],'masters/users/rows'=>['mobile','Mobile'],'masters/vendors/rows'=>['mobile','Mobile'],'masters/transporters/rows'=>['mobile','Mobile']] as $where => [$key, $label]) {
        $number = (string)($body[$key] ?? '');
        if ($path === $where && $number !== '' && $number !== (string)($old[$key] ?? '') && !preg_match('/^\d{10}$/D', $number)) businessError($label . ': enter a 10-digit mobile number.');
    }
    if ($path === 'masters/customers/rows') {
        foreach (['name'=>'Customer name','category_id'=>'Category','city_id'=>'City','mobile'=>'Mobile'] as $key=>$label) if (trim((string)($body[$key] ?? '')) === '') businessError($label . ' is mandatory.');
        if (empty($body['subcategory_ids']) || !is_array($body['subcategory_ids'])) businessError('Choose at least one subcategory.');
        if (!preg_match('/^\d{10}$/', (string)$body['mobile'])) businessError('Enter a 10-digit mobile number.');
        $city = document('masters/city/rows', (string)$body['city_id']);
        if (!$city || ($city['state_id'] ?? '') !== ($body['state_id'] ?? '')) businessError('Choose a city for the selected state.');
        if (!document('masters/customer-category/rows', (string)$body['category_id'])) businessError('Choose a valid customer category.');
        foreach ($body['subcategory_ids'] as $sub) if (!is_string($sub) || !document('masters/customer-subcategory/rows', $sub)) businessError('Choose valid customer subcategories.');
    }
    if ($path === 'design_updates') designStep($id, $body, $old);
    $followup = $path === 'quote_followups' || preg_match('#^leads/[^/]+/followups$#', $path);
    if ($followup && !in_array($body['status'] ?? '', ['Success','Quotation Approved','Quotation Sent','Pending Follow Up'], true) && trim((string)($body['remarks'] ?? '')) === '') businessError('Remarks are mandatory for an unsuccessful follow-up.');
    if ($followup && ($body['status'] ?? '') === 'Quotation Sent') requireScreenshot($body['doc'] ?? null);
    if ($path === 'quotations' && isset($body['sent']) && ($body['sent'] !== ($old['sent'] ?? null)) && !in_array($body['sent'], array_column((array)($old['versions'] ?? []), 'sent'), false)) requireScreenshot($body['sent']['proof'] ?? null);
    if ($path === 'quotations' && ($body['status'] ?? '') === 'Pending Approval' && ($old['status'] ?? '') !== 'Pending Approval') requireScreenshot($body['sent']['proof'] ?? null);
    if (in_array($path, ['recce','designs','quotations'], true)) {
        if (!empty($old['source_locked'])) {
            if ($path === 'quotations' && empty($old['project_id']) && !empty($body['project_id']) && ((document('projects', (string)$body['project_id']) ?? [])['quotation_id'] ?? '') === $id) $old['project_id'] = $body['project_id']; // its own project, made from this quotation
            foreach (['lead_id','project_id','customer_id'] as $key) if (($body[$key] ?? '') !== ($old[$key] ?? '')) businessError('The inherited source and customer cannot be changed.');
            if ($path === 'quotations') foreach (['firm_id','sales_person'] as $key) if (!empty($old[$key]) && ($body[$key] ?? '') !== $old[$key]) businessError('Inherited firm and sales person cannot be changed.');
            $body['source_locked'] = true;
        }
        if (!empty($body['source_locked']) && !empty($body['lead_id']) && empty($body['project_id'])) {
            $lead = document('leads', (string)$body['lead_id']);
            if (!$lead) businessError('The source lead no longer exists.');
            $body['customer_id'] = $lead['customer_id'] ?? '';
            if ($path === 'quotations') { $body['firm_id'] = $lead['firm_id'] ?? ''; if (!empty($lead['owner_id'])) $body['sales_person'] = $lead['owner_id']; }
        }
    }
    // Assign Quotation of a project (owner, 30/12/2026): one only, also when two people press it.
    if ($path === 'quotations' && !$old && ($body['status'] ?? '') === 'Pending Prepare Quotation' && !empty($body['project_id'])) {
        $pr = document('projects', (string)$body['project_id'], true); if (!$pr || ($pr['status'] ?? '') !== 'In Progress' || !empty($pr['order_canceled'])) businessError('This project is not in progress.');
        $pq = !empty($pr['quotation_id']) ? document('quotations', (string)$pr['quotation_id']) : null; if (projectQuotes((string)$body['project_id']) || $pq && ($pq['status'] ?? '') !== 'Canceled') businessError('Project ' . ($pr['no'] ?? '') . ' has a quotation already. Refresh the page.');
    }
    if ($path === 'quotations') quoteNumber($body, $old);
    if ($path === 'designs') { if (isset($old['edits'])) $body['edits'] = $old['edits']; else unset($body['edits']); designLines($body, $old, $id); }
    if ($path === 'designs' && $old && !empty($body['lines']) && ($body['status'] ?? '') === 'Canceled' && ($old['status'] ?? '') !== 'Canceled') foreach (djJobsWith(array_map(fn($l) => 'D:' . $id . ':' . $l['k'], $body['lines'])) as $j) businessError('Designs of this are in Job ' . ($j['no'] ?? '') . ' already, so it can\'t be canceled.');
    if ($path === 'quotations' && $old && ($old['status'] ?? '') === 'Pending Checking' && ($body['status'] ?? '') === 'Pending Sending' && !empty($old['checker']) && $old['checker'] !== ($user['id'] ?? '') && !canManageUsers()) businessError('Only ' . (mNameOf((string)$old['checker']) ?: 'the checker') . ' or an Admin can mark this quotation as checked.');
    if ($path === 'quotations' && $old) {
        if (!empty($old['no'])) { if (isset($old['made_for'])) $body['made_for'] = $old['made_for']; else unset($body['made_for']); } // made against a project or a lead: never changes after it has a number
        $changed = ($body['items'] ?? []) != ($old['items'] ?? []) || ($body['mode'] ?? '') !== ($old['mode'] ?? '');
        $noted = array_values((array)($body['notes'] ?? [])) != array_values((array)($old['notes'] ?? [])); // the notes between the items are printed for the client too
        if (($old['status'] ?? '') === 'Approved' && ($body['status'] ?? '') === 'Approved' && ($noted || ($changed ? !smallQuotationChange($body, $old) : (float)($body['total'] ?? 0) !== (float)($old['total'] ?? 0))) && !projectRevision($body, $old))
            businessError(($old['made_for'] ?? '') === 'project' ? 'This quotation has changed since you opened it. Open it again to edit.' : 'An approved quotation goes back to checking when it is changed.');
        if ($changed) { if (quotationInJobs($id, $body, $old) !== '') { djUnlink(jobProjects($id)); if (($no = quotationInJobs($id, $body, $old)) !== '') businessError($no); } pfQuotationGuard($id, $body, $old); }
    }
    if ($path === 'projects') projectPurpose($id, $body, $old);
    if ($path === 'proformas') pfValidate($id, $body, $old);
    if ($path === 'invoices') { if (!$old && isFoc(document('projects', (string)($body['project_id'] ?? '')))) businessError('This project is free of cost, so billing is not required.'); if ($old) pfInvoiceGuard($body, $old); rcInvoiceGuard($body, $old); }
    if ($path === 'payments' && (float)($body['amount'] ?? 0) != (float)($old['amount'] ?? 0)) businessError('Money is recorded from Add Receipt now. Refresh the page and try again.');
    if ($path === 'installations') checkInstallation($id, $body, $old);
    if ($path === 'masters/job-steps/rows') { // the name is written on every assignment, so it never changes
        $name = trim(preg_replace('/\s+/', ' ', (string)($body['name'] ?? ''))); $slug = stepSlug($name);
        if ($old && $name !== ($old['name'] ?? '')) businessError('The name of a step can\'t be changed. Make it inactive and add a new step.');
        if (!preg_match('/^[\p{L}\p{N} .&\/()+-]{2,40}$/u', $name) || $slug === '') businessError('Use 2 to 40 letters or numbers for the step name.');
        if (in_array($slug, ['assembly','installation','jobs','job-items','sheet','create','delivery','wastage','printing-master'], true)) businessError('"' . $name . '" is already used by the app. Choose another step name.');
        foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='masters/job-steps/rows'")->fetchAll(PDO::FETCH_ASSOC) as $r) if ($r['id'] !== $id && stepSlug((string)(json_decode($r['body'], true)['name'] ?? '')) === $slug) businessError('This step is already there.');
        $body['name'] = $name;
    }
    if ($path === 'jobs') foreach (['need_outsource', 'installer'] as $k) { unset($body[$k]); if (!empty($old[$k])) $body[$k] = $old[$k]; } // changed only by jobtasks
    if ($path === 'job_assign') { fabGuard($body, $old); osGuard($body, $old); }
    if ($path === 'jobs' && !$old) yearNumber($body, 'jobs', 'job', 'Job number');
    // The challan of a Demo project needs remarks (owner, 26/12/2026). One saved before the project became a Demo may stay without.
    if ($path === 'dispatches' && trim((string)($body['remarks'] ?? '')) === '' && (!$old || trim((string)($old['remarks'] ?? '')) !== '') && ((document('projects', (string)($body['project_id'] ?? '')) ?? [])['purpose'] ?? '') === 'Demo') businessError('Write the Delivery Remarks. They are required for a Demo project.');
    if ($path === 'dispatches') dcGuard($id, $body, $old);
    if ($path === 'dispatches' && !$old) yearNumber($body, 'dispatches', 'dc', 'DC No.');
    if ($path === 'jobs' && !$old && empty($body['rework']) && !empty((document('projects', (string)($body['project_id'] ?? '')) ?? [])['order_canceled'])) businessError('This order is canceled, so no new job can be made.');
    if ($path === 'jobs' && !$old && empty($body['rework'])) { $jp = document('projects', (string)($body['project_id'] ?? '')) ?? []; if (!empty($jp['sheet_status']) && $jp['sheet_status'] !== 'Submitted') businessError('Submit the project sheet of this project first. Then jobs can be made.'); }
    if ($path === 'jobs' && !empty($body['rework']) && array_filter((array)($body['items'] ?? []), fn($i) => !empty($i['src']))) businessError('A free rework job is not made from approved designs.');
    // A job has nothing to do with the quotation (owner, 26/12/2026: "No link with quotation"). Only an older job keeps what it had.
    if ($path === 'jobs') { $drop = array_map('strval', array_filter((array)($body['drop_steps'] ?? []), 'is_scalar')); $chg = (array)($body['change'] ?? []); unset($body['drop_steps'], $body['change']); foreach (['unlinked', 'edits'] as $k) if (isset($old[$k])) $body[$k] = $old[$k]; else unset($body[$k]); if (!$old) unset($body['quotation_id']); djCheckTyped($body, $old); }
    $fromDesign = $path === 'jobs' && djCheckJob($id, $body, $old, $chg);
    if ($path === 'jobs' && ($body['items'] ?? null) != ($old['items'] ?? null)) checkParts((array)($body['items'] ?? []));
    if ($path === 'jobs' && !$fromDesign) checkDesignLines($id, $body, $old);
    if ($path === 'jobs' && $old) { $off = djEditGuard($id, $body, $old, $drop); if (($body['status'] ?? '') !== 'Canceled' && ($t = array_merge(djEditText($body, $old), $off, djChanged($id, $body, $old, $chg)))) $body['edits'] = array_slice(array_merge((array)($old['edits'] ?? []), [['at' => gmdate('Y-m-d\TH:i:s\Z'), 'by' => $user['id'] ?? '', 'what' => $t]]), -200); }
    if ($path === 'project_rates') djCheckRates($id, $body, $old);
    if ($path === 'job_templates') { if (($body['item_id'] ?? '') !== $id || !(document('masters/part-names/rows', $id) || ($old && document('masters/items/rows', $id)))) businessError('Choose an item.'); if (empty($body['parts']) || !is_array($body['parts']) || count($body['parts']) > 50) businessError('Add at least one part.'); foreach ($body['parts'] as $p) if (!((float)($p['per'] ?? 0) > 0) || empty($p['steps']) || !is_array($p['steps'])) businessError('Every part needs a quantity and at least one step.'); }
    if ($path === 'projects') projectLead($id, $body, $old);
    if ($path === 'projects' && !empty($body['quotation_id']) && (!$old || ($old['quotation_id'] ?? '') !== $body['quotation_id'])) {
        $qid = (string)$body['quotation_id']; $q = document('quotations', $qid, true);
        if (!$q || ($q['status'] ?? '') !== 'Approved') businessError('Create projects only from successful quotations.');
        foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='projects'")->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $other = json_decode($row['body'], true);
            if ($row['id'] !== $id && ($other['quotation_id'] ?? '') === $qid) businessError('A project already exists for this quotation.');
        }
        if (!empty($q['project_id']) && $q['project_id'] !== $id) businessError('A project already exists for this quotation.');
        $body['lead_id'] = $q['lead_id'] ?? ''; $body['customer_id'] = $q['customer_id'] ?? ''; $body['firm_id'] = $q['firm_id'] ?? '';
    }
}
// Installation can't be given for more than the challan delivered, and never shows more done than was given.
function checkInstallation(string $id, array $b, ?array $old): void {
    if ($old) foreach (['dispatch_id', 'job_id', 'lid'] as $k) if (($b[$k] ?? '') !== ($old[$k] ?? '')) businessError('The challan and item of an installation can\'t be changed.');
    // Who installs and the Installation Person & PPT may both enter work: an entry that is there is never lost, also when both save at the same time.
    $was = array_values((array)($old['log'] ?? [])); if (array_slice(array_values((array)($b['log'] ?? [])), 0, count($was)) != $was) businessError('This installation was updated a moment ago. Close this box and open it again.');
    $d = document('dispatches', (string)($b['dispatch_id'] ?? ''), true); if (!$d || empty($d['installation'])) businessError('This challan needs no installation.');
    $max = 0; foreach ((array)($d['items'] ?? []) as $x) if (($x['job_id'] ?? '') === ($b['job_id'] ?? '') && ($x['lid'] ?? '') === ($b['lid'] ?? '') && ($x['install'] ?? true) !== false) $max += (float)$x['qty'];
    $q = (float)($b['qty'] ?? 0); $done = (float)($b['done'] ?? 0); if (!($q > 0) || $done < 0 || $done > $q + 1e-6) businessError('The installed quantity can\'t be more than the quantity given.');
    $use = !empty($b['closed']) ? $done : $q;
    foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='installations' AND body LIKE ?", ['%"' . $b['dispatch_id'] . '"%'])->fetchAll(PDO::FETCH_ASSOC) as $r) { $o = json_decode($r['body'], true); if ($r['id'] !== $id && ($o['dispatch_id'] ?? '') === $b['dispatch_id'] && $o['job_id'] === $b['job_id'] && $o['lid'] === $b['lid']) $use += !empty($o['closed']) ? (float)$o['done'] : (float)$o['qty']; }
    if ($use > $max + 1e-6) businessError('Only ' . $max . ' of this item is on the challan for installation.');
    if ((trim((string)($b['vendor_id'] ?? '')) === '') === (trim((string)($b['assignee'] ?? '')) === '')) businessError('Choose a person or a vendor.');
    // Installation Person & PPT: one user (ppt_by) or one vendor (ppt_vendor), or nobody. Who is new must be in the list; who stood on this installation before stays, also when Inactive now.
    $u = (string)($b['ppt_by'] ?? ''); $v = (string)($b['ppt_vendor'] ?? ''); if ($u !== '' && $v !== '') businessError('Choose one Installation Person & PPT.');
    $was = $old ?? (!empty($b['from']) ? document('installations', (string)$b['from']) : null) ?? [];
    if ($u !== '' && !in_array($u, [$was['ppt_by'] ?? '', $was['assignee'] ?? ''], true)) instPick('u:' . $u); if ($v !== '' && !in_array($v, [$was['ppt_vendor'] ?? '', $was['vendor_id'] ?? ''], true)) instPick('v:' . $v);
}
/* A design record can hold many designs, one in each row ("lines"): k (its number), item_id, description (the words of the client), location, width, height, uom, qty and st:
   '' is pending, completed waits for the client, approved, canceled. A design given before this has no rows: numbers only, and it stays so.
   What a row says is changed by saving the design, and only while the row is pending. Its status is changed only by a design_updates entry that names the rows (designStep),
   so two people working at the same time never undo each other. The numbers of the design (count, done, job_qty) always come from its rows. */
const DESIGN_UNITS = ['Foot','Inch','cm','Metre'];
const DESIGN_WORDS = ['' => 'pending', 'completed' => 'completed', 'approved' => 'approved by the client', 'canceled' => 'canceled'];
function designNumbers(array &$b): void {
    $n = ['completed' => 0, 'cancel' => 0, 'approved' => 0]; $qty = 0.0; $items = [];
    foreach ($b['lines'] as $l) {
        $s = $l['st'] ?? ''; if ($s === 'canceled') { $n['cancel']++; continue; }
        $qty += (float)$l['qty']; $items[(string)$l['item_id']] = 1; if ($s !== '') $n['completed']++; if ($s === 'approved') $n['approved']++;
    }
    $b['count'] = count($b['lines']); $b['done'] = $n; $b['job_qty'] = round($qty, 3); $b['item_id'] = count($items) === 1 ? (string)array_key_first($items) : ''; $b['uom'] = '';
    if (($b['status'] ?? '') !== 'Canceled') $b['status'] = $b['count'] > $n['completed'] + $n['cancel'] ? 'In Progress' : ($n['completed'] > $n['approved'] ? 'Pending Approval' : 'Completed');
}
function designNow(array $l, string $what): string { return 'Design ' . $l['k'] . ' is ' . DESIGN_WORDS[$l['st'] ?? ''] . ' now, so it can\'t be ' . $what . '. Open the design again.'; }
/* What was changed in a row, in words, for the history of the design. */
function designDiff(array $w, array $n): array {
    $o = []; $v = fn($x) => trim((string)($x ?? '')) === '' ? 'empty' : trim((string)$x); $u = (string)($w['uom'] ?? ''); $u2 = (string)($n['uom'] ?? ''); $iname = fn($l) => (string)($l['item'] ?? '') ?: (mName('part-names', (string)($l['item_id'] ?? '')) ?: (mName('items', (string)($l['item_id'] ?? '')) ?: 'Item'));
    if ((string)($w['item_id'] ?? '') !== (string)($n['item_id'] ?? '')) $o[] = 'Item ' . $iname($w) . ' → ' . $iname($n);
    foreach (['width' => 'Width', 'height' => 'Height'] as $f => $t) if (abs((float)($w[$f] ?? 0) - (float)($n[$f] ?? 0)) > 1e-6) $o[] = $t . ' ' . ((float)($w[$f] ?? 0) > 0 ? (float)$w[$f] : 'empty') . ' → ' . ((float)($n[$f] ?? 0) > 0 ? (float)$n[$f] : 'empty') . ($u === $u2 && $u !== '' ? ' ' . $u : '');
    if ($u !== $u2) $o[] = 'Unit ' . $v($u) . ' → ' . $v($u2); if (abs((float)($w['qty'] ?? 0) - (float)($n['qty'] ?? 0)) > 1e-6) $o[] = 'Quantity ' . (float)($w['qty'] ?? 0) . ' → ' . (float)($n['qty'] ?? 0);
    foreach (['description' => 'Description', 'location' => 'Location'] as $f => $t) if (trim((string)($w[$f] ?? '')) !== trim((string)($n[$f] ?? ''))) $o[] = trim((string)($w[$f] ?? '')) === '' ? $t . ': ' . mb_substr(trim((string)$n[$f]), 0, 120) : $t . ' ' . mb_substr(trim((string)$w[$f]), 0, 120) . ' → ' . mb_substr($v($n[$f] ?? ''), 0, 120);
    return $o;
}
/* A row the client approved, or that waits for the approval, can still be edited while it is in no job (owner, 28/12/2026): it keeps its status and its approval, and the change is written in "edits".
   ed is what the form says of a row that was there when it was opened: 1 changed by this person, 0 not touched. A page opened before this change sends no ed: a finished row must then come back as it is. */
function designLines(array &$b, ?array $old, string $id = ''): void {
    $was = []; foreach ((array)($old['lines'] ?? []) as $l) $was[(string)$l['k']] = $l;
    if (!$was && empty($b['lines'])) { unset($b['lines']); return; }
    if ($old && !$was) businessError('This design was given before designs were kept in rows. Give a new design for more.');
    if (!is_array($b['lines'] ?? null) || !$b['lines']) businessError('Add at least one design.');
    if (count($b['lines']) > 1000) businessError('One design can have at most 1000 rows. Give the rest as another design.');
    $out = []; $seen = []; $items = []; $chg = []; $top = (int)($old['line_seq'] ?? 0); foreach ($was as $k => $l) $top = max($top, (int)$k);
    $base = isset($b['line_base']) ? (int)$b['line_base'] : PHP_INT_MAX; unset($b['line_base']); // the last number the form knew: a later row was added by someone else meanwhile, and stays
    foreach (array_values($b['lines']) as $i => $l) {
        if (!is_array($l)) businessError('A row of this design can\'t be read.');
        $k = (string)($l['k'] ?? ''); $w = $k !== '' && (int)$k <= $base && !isset($seen[$k]) ? ($was[$k] ?? null) : null; if ($w) $seen[$k] = 1;
        $ed = array_key_exists('ed', $l) ? !empty($l['ed']) : null; if ($w && $ed === false) { $out[] = $w; continue; } // not touched: as it is now, also when someone else changed it meanwhile
        if ($w && ($w['st'] ?? '') !== '' && (!$ed || $w['st'] === 'canceled')) { // no longer pending: it stays as it is
            foreach (['item_id','description','location','uom'] as $f) if (trim((string)($l[$f] ?? '')) !== (string)($w[$f] ?? '')) businessError(designNow($w, 'changed'));
            foreach (['width','height','qty'] as $f) if (abs((float)($l[$f] ?? 0) - (float)$w[$f]) > 1e-6) businessError(designNow($w, 'changed'));
            $out[] = $w; continue;
        }
        $row = 'Row ' . ($i + 1) . ': '; $n = ['k' => $w ? $k : ''];
        $n['item_id'] = $x = trim((string)($l['item_id'] ?? '')); if ($x === '' || (($w['item_id'] ?? '') !== $x && !($items[$x] ??= document('masters/part-names/rows', $x)))) businessError($row . 'choose an item.'); // always a name of our own list: Part Names
        $n['item'] = ($w['item_id'] ?? '') === $x ? (string)($w['item'] ?? '') : (string)($items[$x]['name'] ?? ''); if ($n['item'] === '') unset($n['item']); // the lists show it without loading the whole master
        foreach (['description', 'location'] as $f) $n[$f] = mb_substr(trim((string)($l[$f] ?? '')), 0, 500);
        $sized = false; foreach (['width','height'] as $f) if (!in_array($l[$f] ?? '', ['', 0, '0', null], true)) $sized = true; // the size may be left out; with one side the other and the unit are needed
        if (!$sized) $n['width'] = $n['height'] = '';
        foreach ($sized ? ['width' => 'width', 'height' => 'height', 'qty' => 'quantity'] : ['qty' => 'quantity'] as $f => $t) { $x = $l[$f] ?? ''; if (!is_numeric($x) || !is_finite((float)$x) || (float)$x <= 0) businessError($row . 'enter the ' . $t . '.'); $n[$f] = round((float)$x, 3); }
        $n['uom'] = $sized ? (string)($l['uom'] ?? '') : ''; if ($sized && !in_array($n['uom'], DESIGN_UNITS, true)) businessError($row . 'choose the unit: Foot, Inch, cm or Metre.');
        if (!empty($l['sh'])) $n['sh'] = 1; // the description came with a sheet
        if ($w) foreach (['st', 'ok', 'rv', 'note', 'at', 'by'] as $f) if (isset($w[$f])) $n[$f] = $w[$f];
        if ($w && ($w['st'] ?? '') !== '' && ($t = designDiff($w, $n))) $chg[$w['st']][$k] = $t;
        $out[] = $n;
    }
    foreach ($was as $k => $w) if ((int)$k > $base) $out[] = $w;
        elseif (($w['st'] ?? '') !== '' && !isset($seen[(string)$k])) businessError(designNow($w, 'removed'));
    foreach ($out as &$n) if ($n['k'] === '') $n['k'] = (string)(++$top); unset($n);
    if ($chg) { // the design is locked in this save, and a job locks it too, so a design that goes into a job at this moment is seen here
        $src = []; foreach ($chg as $ks) foreach ($ks as $k => $t) { $src['D:' . $id . ':' . $k] = $k; if (!empty($was[$k]['ok'])) $src[(string)$was[$k]['ok']] ??= $k; }
        foreach (djJobsWith(array_keys($src)) as $j) foreach (array_merge(array_keys(djSrcs((array)($j['items'] ?? []))), (array)($j['design_lines'] ?? [])) as $x) if (isset($src[(string)$x])) businessError('Design ' . $src[(string)$x] . ' is in Job ' . ($j['no'] ?? '') . ' already, so it can\'t be changed here. Its size and quantity can be changed in Edit Job until a delivery challan is made, its Item Name as long as nothing is completed.');
        foreach ($chg as $st => $ks) { $what = []; foreach (array_slice($ks, 0, 60, true) as $k => $t) $what[] = array_merge([(string)$k], $t); if (count($ks) > 60) $what[] = ['', 'and ' . (count($ks) - 60) . ' more designs']; $b['edits'][] = ['at' => gmdate('Y-m-d\TH:i:s\Z'), 'by' => (string)($GLOBALS['user']['id'] ?? ''), 'st' => (string)$st, 'lines' => array_map('strval', array_keys($ks)), 'what' => $what]; }
        $b['edits'] = array_slice($b['edits'], -100);
    }
    $b['lines'] = $out; $b['line_seq'] = $top; designNumbers($b);
}
// One step for the rows it names: completed, approved, revised (back to pending, R1, R2 …) or canceled. The design is saved in the same go.
function designStep(string $id, array &$b, ?array $old): void {
    if ($old) { if (isset($old['lines'])) foreach (['design_id','kind','step','lines','completed','cancel','approved','revised'] as $f) if (isset($old[$f])) $b[$f] = $old[$f]; else unset($b[$f]); return; }
    $did = (string)($b['design_id'] ?? ''); $d = $did === '' ? null : document('designs', $did, true); $rows = (array)($d['lines'] ?? []);
    if (!isset($b['lines'])) { if ($rows) businessError('Refresh the page first, then tick the designs.'); return; }
    $step = (string)($b['step'] ?? ''); $from = ['completed' => [''], 'approved' => ['completed'], 'revised' => ['completed','approved'], 'canceled' => ['','completed','approved']][$step] ?? null;
    $ks = array_values(array_unique(array_map('strval', array_filter((array)$b['lines'], 'is_scalar'))));
    if (!$rows || !$from || !$ks) businessError('Tick at least one design.');
    if (($d['status'] ?? '') === 'Canceled') businessError('This design is canceled.');
    $by = (string)($b['by'] ?? ''); $note = trim((string)($b['remarks'] ?? ''));
    if ($note === '' && in_array($step, ['revised','canceled'], true)) businessError($step === 'revised' ? 'Write what the client wants changed.' : 'Write why it is canceled.');
    $at = gmdate('Y-m-d\TH:i:s\Z'); $n = 0; $ok = [];
    foreach ($rows as &$l) {
        if (!in_array((string)$l['k'], $ks, true)) continue; $s = $l['st'] ?? '';
        if (!in_array($s, $from, true)) businessError('Design ' . $l['k'] . ' is ' . DESIGN_WORDS[$s] . ' now. Look at the list again.');
        if ($s === 'approved' && !empty($l['ok'])) $ok[(string)$l['ok']] = 1;
        unset($l['st'], $l['ok']); if ($step === 'revised') $l['rv'] = (int)($l['rv'] ?? 0) + 1; else $l['st'] = $step; if ($step === 'approved') $l['ok'] = $id;
        $l['at'] = $at; $l['by'] = $by; $l['note'] = $note; $n++;
    }
    unset($l);
    if ($n !== count($ks)) businessError('Some of these designs are not there any more. Look at the list again.');
    if ($ok) foreach (djJobsWith(array_map(fn($k) => 'D:' . $did . ':' . $k, $ks)) as $j) businessError('These designs are in Job ' . ($j['no'] ?? '') . ' already, so they can\'t be changed here.');
    if ($ok) foreach (query("SELECT body FROM umang_documents WHERE collection_path='jobs' AND (" . implode(' OR ', array_fill(0, count($ok), 'body LIKE ?')) . ')', array_map(fn($x) => '%"' . $x . '"%', array_map('strval', array_keys($ok))))->fetchAll(PDO::FETCH_COLUMN) as $raw) {
        $j = json_decode($raw, true); if (($j['status'] ?? '') !== 'Canceled' && array_intersect(array_map('strval', array_keys($ok)), (array)($j['design_lines'] ?? []))) businessError('These designs are in Job ' . ($j['no'] ?? '') . ' already, so they can\'t be changed here.');
    }
    $b['lines'] = $ks; $b['kind'] = ['approved' => 'approval', 'revised' => 'revise'][$step] ?? 'work'; unset($b['completed'], $b['cancel'], $b['approved'], $b['revised']); $b[$step === 'canceled' ? 'cancel' : $step] = $n;
    $d['lines'] = $rows; designNumbers($d); $d['updatedAt'] = $at;
    query('INSERT INTO umang_documents(collection_path,id,body) VALUES(?,?,?) ON DUPLICATE KEY UPDATE body=VALUES(body)', ['designs', $did, json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
}
/* The approved designs a job is made for. A line is one approval of the client (design_updates, kind "approval"), of a design of this project or of its lead.
   It stands in one live job only; canceling the job frees it. The job has the designer of its first line, whatever the form sent. */
function checkDesignLines(string $id, array &$body, ?array $old): void {
    if (!isset($body['design_lines'])) { if (!$old && designJobsOnly()) businessError('Tick the approved designs for this job.'); return; }
    $l = array_values(array_unique(array_filter((array)$body['design_lines'], 'is_string'))); $was = (array)($old['design_lines'] ?? []); $body['design_lines'] = $l;
    if (!$l) { if (!$old && designJobsOnly()) businessError('Tick the approved designs for this job.'); return; }
    if (($body['status'] ?? '') === 'Canceled') return;
    if (!empty($body['rework'])) businessError('A free rework job is not made from approved designs.');
    $new = array_values(array_diff($l, $was)); $pid = (string)($body['project_id'] ?? ''); $lead = (string)((document('projects', $pid) ?? [])['lead_id'] ?? '');
    if ($rows = array_values(array_filter($new, 'djParse'))) djTake($rows, $pid, $id);
    $new = array_values(array_diff($new, $rows));
    foreach ($new as $x) {
        $u = document('design_updates', $x, true); $d = $u ? document('designs', (string)($u['design_id'] ?? ''), !empty($u['lines'])) : null; // locked, so two people can't take the same line
        if (!$d || ($u['kind'] ?? '') !== 'approval' || !((float)($u['approved'] ?? 0) > 0)) businessError('Only designs approved by the client can be put in a job.');
        if (!empty($d['lines']) && !array_filter($d['lines'], fn($r) => ($r['ok'] ?? '') === $x)) businessError('These designs are being revised, so they can\'t be put in a job.');
        if (($d['project_id'] ?? '') !== $pid && !(empty($d['project_id']) && $lead !== '' && ($d['lead_id'] ?? '') === $lead)) businessError('These approved designs belong to another project.');
    }
    if ($new) foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='jobs' AND id<>? AND (" . implode(' OR ', array_fill(0, count($new), 'body LIKE ?')) . ')', array_merge([$id], array_map(fn($x) => '%"' . $x . '"%', $new)))->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $j = json_decode($r['body'], true); if (($j['status'] ?? '') !== 'Canceled' && array_intersect($new, (array)($j['design_lines'] ?? []))) businessError('These approved designs are already in Job ' . ($j['no'] ?? '') . '. Refresh the page.');
    }
    $first = djParse($l[0]) ? ['design_id' => djParse($l[0])[0]] : document('design_updates', $l[0]); $d = $first ? document('designs', (string)($first['design_id'] ?? '')) : null; if ($d) $body['designer'] = (string)($d['designer'] ?? '');
}
function stepSlug(string $s): string { return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(trim($s))), '-'); }
// The parts of a job item: own numbers, quantity = quantity in one piece x job quantity, and at least one step each.
function checkParts(array $items): void {
    $seen = [];
    foreach ($items as $it) {
        $lids = [(string)($it['lid'] ?? '')]; $ps = (array)($it['parts'] ?? []);
        if (($it['type'] ?? '') === 'Readymade' && $ps) businessError('A Readymade item has no parts.');
        foreach ($ps as $p) {
            if (empty($p['steps']) || !is_array($p['steps'])) businessError('Every part needs at least one step.');
            if (!((float)($p['per'] ?? 0) > 0) || abs((float)($p['qty'] ?? 0) - (float)$p['per'] * (float)($it['qty'] ?? 0)) > 0.01) businessError('The quantity of a part is not right. Open the job again.');
            if (isset($p['pcs']) && (!is_numeric($p['pcs']) || (float)$p['pcs'] < 1 || (float)$p['pcs'] > 100000 || floor((float)$p['pcs']) != (float)$p['pcs'])) businessError('Pieces in 1 item must be a whole number, 1 or more.');
            if (count($ps) > 1 && trim((string)($p['name'] ?? '')) === '') businessError('Enter a name for every part.');
            if ((string)($p['lid'] ?? '') !== $lids[0]) $lids[] = (string)($p['lid'] ?? '');
        }
        foreach ($lids as $l) { if ($l === '' || isset($seen[$l])) businessError('Two job items have the same number. Open the job again.'); $seen[$l] = 1; }
    }
}
// With no new approval, an approved quotation may gain charge lines (they wait to be checked), and a waiting charge may be marked checked. Nothing else.
function smallQuotationChange(array $body, array $old): bool {
    if (($body['mode'] ?? '') !== ($old['mode'] ?? '')) return false;
    $lines = function (array $doc): array { $o = []; foreach (array_values((array)($doc['items'] ?? [])) as $i => $it) $o['k' . (string)(($it['lk'] ?? '') === '' ? $i : $it['lk'])] = $it; return $o; };
    $plain = fn($l) => array_diff_key((array)$l, ['lk' => 1, 'chk' => 1, 'chk_by' => 1, 'chk_at' => 1]);
    $was = $lines($old); $now = $lines($body); $more = array_diff_key($now, $was);
    foreach ($was as $k => $l) if (!isset($now[$k]) || $plain($now[$k]) != $plain($l) || (($l['chk'] ?? '') !== ($now[$k]['chk'] ?? '') && !(($l['chk'] ?? '') === 'pending' && ($now[$k]['chk'] ?? '') === 'ok'))) return false;
    foreach ($more as $l) if (($l['kind'] ?? '') !== 'charge' || ($l['chk'] ?? '') !== 'pending') return false;
    return $more || (float)($body['total'] ?? 0) === (float)($old['total'] ?? 0);
}
/* A quotation made against a project is approved again at once when it is revised (owner, 24/12/2026). It must be a new revision, with the version before it kept. */
function projectRevision(array $body, array $old): bool {
    if (($old['made_for'] ?? '') !== 'project' || empty($old['project_id'])) return false;
    $had = array_values((array)($old['versions'] ?? [])); $now = array_values((array)($body['versions'] ?? [])); $kept = (array)(end($now) ?: []);
    return (int)($body['revision'] ?? 0) === (int)($old['revision'] ?? 0) + 1 && count($now) === count($had) + 1
        && (int)($kept['rev'] ?? -1) === (int)($old['revision'] ?? 0) && (float)($kept['total'] ?? 0) === (float)($old['total'] ?? 0);
}
function jobProjects(string $qid): array { $o = []; foreach (query("SELECT body FROM umang_documents WHERE collection_path='jobs' AND body LIKE ?", ['%"' . $qid . ':%'])->fetchAll(PDO::FETCH_COLUMN) as $raw) $o[] = (string)(json_decode($raw, true)['project_id'] ?? ''); return $o; }
// Only for a line that an older job is still billed from, because it is on a proforma (see djUnlink): it keeps its item, size and unit, and can't drop below the quantity in that job. Returns why the change is refused, or ''.
function quotationInJobs(string $id, array $body, array $old): string {
    $used = [];
    foreach (query("SELECT body FROM umang_documents WHERE collection_path='jobs' AND body LIKE ?", ['%"' . $id . ':%'])->fetchAll(PDO::FETCH_COLUMN) as $raw) {
        $job = json_decode($raw, true); if (($job['status'] ?? '') === 'Canceled') continue;
        foreach ((array)($job['items'] ?? []) as $it) { $src = explode(':', (string)($it['src'] ?? ''), 2); if ($src[0] === $id && isset($src[1])) $used['k' . $src[1]] = ($used['k' . $src[1]] ?? 0) + (float)($it['qty'] ?? 0); }
    }
    if (!$used) return '';
    $lines = function (array $doc): array { $o = []; foreach (array_values((array)($doc['items'] ?? [])) as $i => $it) $o['k' . (string)(($it['lk'] ?? '') === '' ? $i : $it['lk'])] = $it; return $o; };
    $was = $lines($old); $now = $lines($body);
    foreach ($used as $key => $qty) {
        if (!isset($was[$key])) continue;
        if (!isset($now[$key])) return 'An item that is already billed for a job can\'t be removed from the quotation. Cancel its proforma first.';
        foreach (['item_id', 'width', 'height', 'uom'] as $f) if (trim((string)($now[$key][$f] ?? '')) !== trim((string)($was[$key][$f] ?? ''))) return 'The item, size and unit can\'t be changed for an item that is already billed for a job. Cancel its proforma first.';
        if ((float)($now[$key]['qty'] ?? 0) < $qty - 1e-6) return 'The quantity can\'t be less than what is in the billed job. Cancel its proforma first.';
    }
    return '';
}
// The project number is written on its quotation together with the project: both are saved, or neither.
/* Design Missing Project (owner, 29/12/2026): a project can be made from a lead without a quotation. Before, only an approved quotation joined the two, and the approved designs of the lead never came to a job.
   One project for a lead this way; every approved quotation still makes its own. Linking a project that is there already was not wanted ("Link Project no need"), so the lead of a project stays. */
function projectLead(string $id, array &$b, ?array $old): void {
    $l = (string)($b['lead_id'] ?? ''); $was = (string)($old['lead_id'] ?? ''); $qid = (string)($b['quotation_id'] ?? '');
    if ($l === $was || ($qid !== '' && $qid !== (string)($old['quotation_id'] ?? ''))) return; // a project made from a quotation takes the lead of that quotation, see below
    if ($old) businessError('The lead of a project can\'t be changed.');
    $lead = document('leads', $l, true); if (!$lead || (partUser() && !partFind('leads', $l))) businessError('This lead no longer exists.'); if (($lead['status'] ?? '') === 'Canceled') businessError('This lead is canceled.');
    $b['customer_id'] = $lead['customer_id'] ?? '';
    foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='projects' AND body LIKE ?", ['%"' . $l . '"%'])->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $x = json_decode($r['body'], true); if (($x['lead_id'] ?? '') === $l && ($x['status'] ?? '') !== 'Canceled') businessError('Project ' . ($x['no'] ?? '') . ' is there for this lead already.');
    }
}
/* The quotation of a lead goes to the project that was made from the lead without it, so that no second project is made from it: when the project is made, and when the quotation is approved later.
   Only an approved one of the same firm and customer, and only while the project has no other quotation. */
function projectQuotes(string $pid): bool { // has the project a quotation?
    foreach (query("SELECT body FROM umang_documents WHERE collection_path='quotations' AND body LIKE ?", ['%"' . $pid . '"%'])->fetchAll(PDO::FETCH_COLUMN) as $r) { $q = json_decode($r, true); if (($q['project_id'] ?? '') === $pid && ($q['status'] ?? '') !== 'Canceled') return true; } return false;
}
function leadQuotation(string $id, array $p): void {
    $l = (string)($p['lead_id'] ?? ''); if ($l === '' || !empty($p['quotation_id']) || projectQuotes($id)) return; $best = null;
    foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='quotations' AND body LIKE ?", ['%"' . $l . '"%'])->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $q = json_decode($r['body'], true); if (($q['lead_id'] ?? '') !== $l || ($q['status'] ?? '') !== 'Approved' || !empty($q['project_id']) || ($q['firm_id'] ?? '') !== ($p['firm_id'] ?? '') || ($q['customer_id'] ?? '') !== ($p['customer_id'] ?? '')) continue;
        $k = ($q['approved_at'] ?? '') . '|' . ($q['approved_time'] ?? '') . '|' . $r['id']; if (!$best || $k > $best[0]) $best = [$k, (string)$r['id']];
    }
    if ($best && ($q = document('quotations', $best[1], true)) && empty($q['project_id'])) { $q['project_id'] = $id; query('INSERT INTO umang_documents(collection_path,id,body) VALUES(?,?,?) ON DUPLICATE KEY UPDATE body=VALUES(body)', ['quotations', $best[1], json_encode($q, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]); }
}
function leadProject(array &$q, ?array $old): void {
    if (($q['status'] ?? '') !== 'Approved' || ($old['status'] ?? '') === 'Approved' || !empty($q['project_id']) || empty($q['lead_id'])) return; $hit = [];
    foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='projects' AND body LIKE ?", ['%"' . $q['lead_id'] . '"%'])->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $p = json_decode($r['body'], true); if (($p['lead_id'] ?? '') === $q['lead_id'] && ($p['status'] ?? '') === 'In Progress' && empty($p['order_canceled']) && empty($p['quotation_id']) && ($p['firm_id'] ?? '') === ($q['firm_id'] ?? '') && ($p['customer_id'] ?? '') === ($q['customer_id'] ?? '') && !projectQuotes((string)$r['id'])) $hit[] = (string)$r['id'];
    }
    if (count($hit) === 1) $q['project_id'] = $hit[0];
}
function linkQuotation(string $id, array $p): void {
    $qid = (string)($p['quotation_id'] ?? ''); $q = $qid === '' ? null : document('quotations', $qid, true);
    if (!$q || !empty($q['project_id'])) return;
    $q['project_id'] = $id;
    query('INSERT INTO umang_documents(collection_path,id,body) VALUES(?,?,?) ON DUPLICATE KEY UPDATE body=VALUES(body)', ['quotations', $qid, json_encode($q, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
}
/* Everything against a deleted recce: its Recce Worked entries, their files and its PPT, its WhatsApp messages,
   its number in the lead's follow-ups, and its lines in cancelled Work Orders (a cancelled Work Order left with no line goes too). */
$PURGE_FILES = [];
function purgeRecce(string $id, array $r, array $more = []): void {
    global $PURGE_FILES; $files = [];
    $pick = function ($f) use (&$files) { if (is_array($f) && preg_match('/^[a-f0-9]{32}$/', (string)($f['id'] ?? ''))) $files[] = (string)$f['id']; };
    foreach (['ppt','ppt2','ppt_doc'] as $k) $pick($r[$k] ?? null); foreach ($more as $f) $pick($f);
    foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='recce_updates' AND body LIKE ?", ['%"' . $id . '"%'])->fetchAll(PDO::FETCH_ASSOC) as $u) {
        $b = json_decode($u['body'], true); if (($b['recce_id'] ?? '') !== $id) continue;
        $pick($b['ppt_doc'] ?? null); $pick($b['ppt_doc2'] ?? null); query("DELETE FROM umang_documents WHERE collection_path='recce_updates' AND id=?", [$u['id']]);
    }
    foreach (query("SELECT id,body FROM umang_documents WHERE collection_path='message_log' AND body LIKE ?", ['%' . $id . '%'])->fetchAll(PDO::FETCH_ASSOC) as $m) if ((json_decode($m['body'], true)['ref'] ?? '') === 'recce/' . $id) query("DELETE FROM umang_documents WHERE collection_path='message_log' AND id=?", [$m['id']]);
    $no = (string)($r['no'] ?? '');
    if ($no !== '' && !empty($r['lead_id'])) foreach (query('SELECT id,body FROM umang_documents WHERE collection_path=?', ['leads/' . $r['lead_id'] . '/followups'])->fetchAll(PDO::FETCH_ASSOC) as $f) {
        $b = json_decode($f['body'], true); if (!in_array($no, (array)($b['work_nos'] ?? []), true)) continue;
        $b['work_nos'] = array_values(array_filter((array)$b['work_nos'], fn($x) => $x !== $no)); if (!$b['work_nos']) unset($b['work_nos']);
        query('INSERT INTO umang_documents(collection_path,id,body) VALUES(?,?,?) ON DUPLICATE KEY UPDATE body=VALUES(body)', ['leads/' . $r['lead_id'] . '/followups', $f['id'], json_encode($b, JSON_UNESCAPED_UNICODE)]);
    }
    foreach (['work_orders', 'work_order_versions'] as $c) foreach (query('SELECT id,body FROM umang_documents WHERE collection_path=? AND body LIKE ?', [$c, '%"' . $id . '"%'])->fetchAll(PDO::FETCH_ASSOC) as $w) {
        $b = json_decode($w['body'], true); if (!in_array($b['status'] ?? '', ['Cancelled', 'Canceled'], true)) continue;
        $keep = array_values(array_filter((array)($b['lines'] ?? []), fn($l) => !(($l['kind'] ?? '') === 'recce' && ($l['source_id'] ?? '') === $id)));
        if (count($keep) === count((array)($b['lines'] ?? []))) continue;
        $woId = $c === 'work_orders' ? $w['id'] : (string)($b['work_order_id'] ?? '');
        $money = $woId !== '' && query("SELECT 1 FROM umang_documents WHERE collection_path IN ('vendor_payments','vendor_allocations','vendor_refunds','finance_events') AND body LIKE ? LIMIT 1", ['%"' . $woId . '"%'])->fetchColumn();
        if (!$keep && !$money) query('DELETE FROM umang_documents WHERE collection_path=? AND id=?', [$c, $w['id']]);
        else { $b['lines'] = $keep; query('INSERT INTO umang_documents(collection_path,id,body) VALUES(?,?,?) ON DUPLICATE KEY UPDATE body=VALUES(body)', [$c, $w['id'], json_encode($b, JSON_UNESCAPED_UNICODE)]); }
    }
    foreach (array_unique($files) as $fid) {
        if (query("SELECT 1 FROM umang_documents WHERE body LIKE ? AND NOT (collection_path='recce' AND id=?) LIMIT 1", ['%"' . $fid . '"%', $id])->fetchColumn()) continue;
        query('DELETE FROM umang_files WHERE id=?', [$fid]); $PURGE_FILES[] = $fid;
    }
}
function purgeFilesNow(): void { global $PURGE_FILES, $privateStorage; foreach ($PURGE_FILES as $fid) @unlink($privateStorage . '/' . $fid); $PURGE_FILES = []; }
function mNameOf(string $id): string { $u = $id === '' ? null : document('masters/users/rows', $id); return (string)($u['name'] ?? ''); }
/* A new job gets its number here, in the same save: the highest number of its financial year + 1, while no other job can take one.
   A save that fails takes no number, so none goes missing. A number sent with the job (older entries) is kept only if no other job has it. */
function yearNumber(array &$b, string $path, string $key, string $label, ?callable $write = null, ?callable $mine = null): void {
    $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($b['date'] ?? '')) ? $b['date'] : (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
    $y = (int)substr($d, 0, 4); $st = (int)substr($d, 5, 2) >= 4 ? $y : $y - 1; $fy = sprintf('%02d-%02d', $st % 100, ($st + 1) % 100);
    query('INSERT IGNORE INTO umang_leases(lease_key,holder,expires_at) VALUES(?,?,0)', [$key . 'no/' . $fy, '']);
    query('SELECT holder FROM umang_leases WHERE lease_key=? FOR UPDATE', [$key . 'no/' . $fy]);
    $top = 0; $used = [];
    foreach (query("SELECT body FROM umang_documents WHERE collection_path=?", [$path])->fetchAll(PDO::FETCH_COLUMN) as $raw) { $x = json_decode($raw, true); $used[(string)($x['no'] ?? '')] = 1; if (($x['fy'] ?? '') === $fy && (!$mine || $mine($x))) $top = max($top, (int)($x['seq'] ?? 0)); }
    if (trim((string)($b['no'] ?? '')) !== '') { if (isset($used[(string)$b['no']])) businessError($label . ' ' . $b['no'] . ' is already used. Save again to get the next number.'); return; }
    $start = (int)((document('counters', $key . '-' . $fy) ?? [])['next'] ?? 0); if ($start > $top + 1) $top = $start - 1; // a starting number set for the year is kept
    $b['fy'] = $fy; $b['seq'] = $top + 1; $b['no'] = $write ? $write(str_replace('-', '/', $fy), $top + 1) : str_replace('-', '/', $fy) . ' - ' . ($top + 1);
    query('INSERT INTO umang_documents(collection_path,id,body) VALUES(?,?,?) ON DUPLICATE KEY UPDATE body=VALUES(body)', ['counters', $key . '-' . $fy, json_encode(['next' => $top + 2])]);
}
function requireScreenshot(mixed $file): void {
    if (!is_array($file) || empty($file['id'])) businessError('Upload the sending screenshot.');
    $stored = query('SELECT mime FROM umang_files WHERE id=?', [(string)$file['id']])->fetchColumn();
    if (!in_array($stored, ['image/jpeg','image/png','image/webp'], true)) businessError('Sending proof must be an uploaded screenshot image.');
}

txBegin();
if ($path === 'counters') {
    $lease = query('SELECT holder,expires_at FROM umang_leases WHERE lease_key=? FOR UPDATE', [$path . '/' . $id])->fetch(PDO::FETCH_ASSOC);
    $holder = hash('sha256', session_id() . ':' . (string)($input['holder'] ?? ''));
    if (!$lease || (float)$lease['expires_at'] < microtime(true) || !hash_equals($lease['holder'], $holder)) { txRollback(); reject('Number reservation expired. Try again.', 409, 'unavailable'); }
}
$old = document($path, $id, true);
if ($action === 'delete') {
    if ($path === 'counters') { txRollback(); reject('Counters cannot be deleted.'); }
    if ($path === 'proformas' || ($path === 'invoices' && (!empty($old['proforma_ids']) || !empty($old['opening']) || (float)($old['paid'] ?? 0) > 0)) || ($path === 'payments' && (float)($old['amount'] ?? 0) > 0)) businessError('This record can\'t be deleted. Cancel it instead.');
    if ($path === 'masters/job-steps/rows') businessError('A step can\'t be deleted, because old jobs use its name. Make it inactive instead.');
    if ($path === 'job_assign' && ($old['stage'] ?? '') === 'Fabrication' && !fabMay(fabProject($old))) businessError(FAB_NO);
    // A recce is deleted only by an Admin and never while a Work Order that is not cancelled has it. Everything against it goes too, and no copy is kept.
    if ($path === 'recce' && $old) {
        if (!canManageUsers()) businessError('Only an Admin can delete a recce.');
        foreach (query("SELECT body FROM umang_documents WHERE collection_path='work_orders' AND body LIKE ?", ['%"' . $id . '"%'])->fetchAll(PDO::FETCH_COLUMN) as $raw) {
            $w = json_decode($raw, true); if (in_array($w['status'] ?? '', ['Cancelled', 'Canceled'], true)) continue;
            foreach ((array)($w['lines'] ?? []) as $l) if (($l['kind'] ?? '') === 'recce' && ($l['source_id'] ?? '') === $id) businessError('This recce is on Work Order ' . ($w['no'] ?? '') . '. Cancel it there first.');
        }
        purgeRecce($id, $old);
    }
    if (str_starts_with($path, 'masters/')) {
        if (!empty($old['protected'])) businessError('This fixed master cannot be deleted.');
        foreach (query('SELECT collection_path,id,body FROM umang_documents')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if ($row['collection_path'] === $path && $row['id'] === $id) continue;
            if (hasReference(json_decode($row['body'], true), $id)) businessError('This master is used by existing records. Make it inactive instead.');
        }
    }
    query('DELETE FROM umang_documents WHERE collection_path=? AND id=?', [$path, $id]);
} else {
    $body = $input['data'] ?? null;
    if (!is_array($body)) { txRollback(); reject('Invalid record.'); }
    if ($action === 'update' && !$old) { txRollback(); reject('Record no longer exists.', 404); }
    if ($action === 'update') $body = array_merge($old, $body);
    validateOperations($path, $id, $body, $old);
    if ($path === 'quotations') leadProject($body, $old);
    if ($path !== 'counters' && $path !== 'masters/users/rows') { // who typed it in, kept apart from any "Entered By" or "Update By" field on the form
        $now = gmdate('Y-m-d\TH:i:s\Z');
        if ($old) { $body['rec_by'] = $old['rec_by'] ?? ''; $body['rec_at'] = $old['rec_at'] ?? ''; $body['upd_by'] = $user['id']; $body['upd_at'] = $now; }
        else { $body['rec_by'] = $user['id']; $body['rec_at'] = $now; }
    }
    if ($path === 'masters/users/rows') {
        unset($body['has_password'], $body['owner'], $body['id']); $body = insMoved($body); // a page opened before the change still sends the older names
        if (empty($body['pw_hash']) && $old) { $body['pw_hash'] = $old['pw_hash'] ?? ''; $body['pw_salt'] = $old['pw_salt'] ?? ''; }
        if (!preg_match('/^[a-f0-9]{64}$/', (string)($body['pw_hash'] ?? '')) || !preg_match('/^[a-f0-9]{32}$/', (string)($body['pw_salt'] ?? ''))) { txRollback(); reject('Set a password for this user.'); }
        foreach (['perm_add', 'perm_edit'] as $pk) if (array_key_exists($pk, $body) && $body[$pk] !== null && (!is_array($body[$pk]) || count(array_filter($body[$pk], 'is_string')) !== count($body[$pk]))) { txRollback(); reject('Invalid rights.'); }
        if (array_key_exists('data_own', $body) && (!is_array($body['data_own']) || array_diff($body['data_own'], ['leads','recce','installation','design','quotations','projects','invoices','complaints','outsource']))) { txRollback(); reject('Invalid data choice.'); }
        if (isset($body['allowed_views']) && (!is_array($body['allowed_views']) || count(array_filter($body['allowed_views'], 'is_string')) !== count($body['allowed_views']))) { txRollback(); reject('Invalid view permissions.'); }
        if (empty($body['name']) || empty($body['email'])) { txRollback(); reject('User name and email are required.'); }
        if (strcasecmp((string)$body['name'], (string)$config['admin_username']) === 0 || strcasecmp((string)$body['email'], (string)$config['admin_username']) === 0) { txRollback(); reject('This administrator login is reserved.'); }
    }
    if ($path === 'counters' && (!isset($body['next']) || !is_int($body['next']) || $body['next'] < (int)($old['next'] ?? 1))) { txRollback(); reject('Invalid counter value.'); }
    query('INSERT INTO umang_documents(collection_path,id,body) VALUES(?,?,?) ON DUPLICATE KEY UPDATE body=VALUES(body)', [$path, $id, json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
    if ($path === 'projects') { linkQuotation($id, $body); if (!$old) leadQuotation($id, $body); }
    if ($path === 'job_assign') osAfter($body, $old);
    if ($path === 'dispatches') { if (!$old) instAuto($id, $body); elseif (($body['items'] ?? null) != ($old['items'] ?? null) || !empty($body['installation']) !== !empty($old['installation'])) dcAfter($id, $body, $old); }
    if (in_array($path, ['dispatches', 'proformas'], true)) dcMark((string)($body['project_id'] ?? ''));
    if ($path === 'proformas' && $old && ($body['status'] ?? '') === 'Canceled' && ($old['status'] ?? '') !== 'Canceled') djUnlink([(string)($body['project_id'] ?? '')]);
    if ($path === 'counters') query('UPDATE umang_leases SET expires_at=0 WHERE lease_key=?', [$path . '/' . $id]);
}
txCommit();
purgeFilesNow();
if (in_array($path, ['projects', 'masters/users/rows'], true) && $action !== 'delete') imsProjectsLater();
if ($action !== 'delete') { try { msgOnWrite($path, $id, $old, $body); } catch (Throwable $e) { error_log('Umang messaging queue: ' . get_class($e)); } }
reply(['ok' => true, 'id' => $id]);
