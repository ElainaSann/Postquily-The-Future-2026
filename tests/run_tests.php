<?php

declare(strict_types=1);

/**
 * Standalone non-destructive CLI test suite for Postquily.
 *
 * Usage: php tests/run_tests.php
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This test suite must be run from the CLI.\n");
    exit(1);
}

define('PQ_TEST_ROOT', dirname(__DIR__));

// ---------------------------------------------------------------------------
// Minimal SQLite3 fallback when ext-sqlite3 is not installed in the CLI/CGI
// environment (uses python3's built-in sqlite3 module on a temp file).
// When ext-sqlite3 IS loaded, the native SQLite3 extension is used directly.
// ---------------------------------------------------------------------------
function getSqlite3PolyfillCode(): string
{
    return <<<'PHP'
<?php
if (!class_exists('SQLite3', false)) {
    if (!defined('SQLITE3_ASSOC')) define('SQLITE3_ASSOC', 1);
    if (!defined('SQLITE3_NUM')) define('SQLITE3_NUM', 2);
    if (!defined('SQLITE3_BOTH')) define('SQLITE3_BOTH', 3);
    if (!defined('SQLITE3_INTEGER')) define('SQLITE3_INTEGER', 1);
    if (!defined('SQLITE3_FLOAT')) define('SQLITE3_FLOAT', 2);
    if (!defined('SQLITE3_TEXT')) define('SQLITE3_TEXT', 3);
    if (!defined('SQLITE3_BLOB')) define('SQLITE3_BLOB', 4);
    if (!defined('SQLITE3_NULL')) define('SQLITE3_NULL', 5);
    if (!defined('SQLITE3_OPEN_READONLY')) define('SQLITE3_OPEN_READONLY', 1);
    if (!defined('SQLITE3_OPEN_READWRITE')) define('SQLITE3_OPEN_READWRITE', 2);
    if (!defined('SQLITE3_OPEN_CREATE')) define('SQLITE3_OPEN_CREATE', 4);

    class SQLite3Result
    {
        private array $columns;
        private array $rows;
        private int $pos = 0;

        public function __construct(array $columns, array $rows)
        {
            $this->columns = $columns;
            $this->rows = $rows;
        }

        public function fetchArray(int $mode = SQLITE3_BOTH): array|false
        {
            if ($this->pos >= count($this->rows)) {
                return false;
            }
            $row = $this->rows[$this->pos++];
            $out = [];
            foreach ($this->columns as $idx => $name) {
                $val = $row[$idx] ?? null;
                if ($mode === SQLITE3_NUM || $mode === SQLITE3_BOTH) {
                    $out[$idx] = $val;
                }
                if ($mode === SQLITE3_ASSOC || $mode === SQLITE3_BOTH) {
                    $out[$name] = $val;
                }
            }
            return $out;
        }

        public function numColumns(): int
        {
            return count($this->columns);
        }

        public function columnName(int $column): string|false
        {
            return $this->columns[$column] ?? false;
        }

        public function reset(): bool
        {
            $this->pos = 0;
            return true;
        }

        public function finalize(): bool
        {
            return true;
        }
    }

    class SQLite3Stmt
    {
        private SQLite3 $db;
        private string $sql;
        private array $bindings = [];

        public function __construct(SQLite3 $db, string $sql)
        {
            $this->db = $db;
            $this->sql = $sql;
        }

        public function bindValue(string|int $param, mixed $value, int $type = SQLITE3_TEXT): bool
        {
            if ($value === null || $type === SQLITE3_NULL) {
                $val = null;
            } elseif ($type === SQLITE3_INTEGER) {
                $val = (int)$value;
            } elseif ($type === SQLITE3_FLOAT) {
                $val = (float)$value;
            } else {
                $val = (string)$value;
            }
            $this->bindings[(string)$param] = $val;
            return true;
        }

        public function execute(): SQLite3Result|false
        {
            return $this->db->_runPrepared($this->sql, $this->bindings);
        }

        public function close(): bool
        {
            return true;
        }
    }

    class SQLite3
    {
        private string $path;
        private bool $isTempMemory = false;
        private int $lastInsertId = 0;
        private int $lastChanges = 0;
        private string $lastError = '';
        private int $lastErrorCode = 0;

        public function __construct(string $filename, int $flags = SQLITE3_OPEN_READWRITE | SQLITE3_OPEN_CREATE, string $encryptionKey = '')
        {
            if ($filename === ':memory:' || $filename === '') {
                $this->path = tempnam(sys_get_temp_dir(), 'pq_mem_db_') ?: (sys_get_temp_dir() . '/pq_mem_' . bin2hex(random_bytes(4)) . '.db');
                $this->isTempMemory = true;
            } else {
                $this->path = $filename;
            }
        }

        public function __destruct()
        {
            if ($this->isTempMemory && is_file($this->path)) {
                @unlink($this->path);
            }
        }

        public function busyTimeout(int $milliseconds): bool { return true; }
        public function close(): bool { return true; }
        public function lastInsertRowID(): int { return $this->lastInsertId; }
        public function changes(): int { return $this->lastChanges; }
        public function lastErrorMsg(): string { return $this->lastError; }
        public function lastErrorCode(): int { return $this->lastErrorCode; }

        public static function escapeString(string $string): string
        {
            return str_replace("'", "''", $string);
        }

        public function exec(string $query): bool
        {
            $res = $this->_bridgeCall('exec', $query, []);
            return $res !== null;
        }

        public function query(string $query): SQLite3Result|false
        {
            $res = $this->_bridgeCall('query', $query, []);
            if ($res === null) {
                return false;
            }
            return new SQLite3Result($res['columns'] ?? [], $res['rows'] ?? []);
        }

        public function querySingle(string $query, bool $entireRow = false): mixed
        {
            $res = $this->query($query);
            if ($res === false) {
                return false;
            }
            $row = $res->fetchArray($entireRow ? SQLITE3_ASSOC : SQLITE3_NUM);
            if ($row === false) {
                return $entireRow ? [] : null;
            }
            return $entireRow ? $row : ($row[0] ?? null);
        }

        public function prepare(string $query): SQLite3Stmt|false
        {
            return new SQLite3Stmt($this, $query);
        }

        public function _runPrepared(string $sql, array $bindings): SQLite3Result|false
        {
            $res = $this->_bridgeCall('prepared', $sql, $bindings);
            if ($res === null) {
                return false;
            }
            return new SQLite3Result($res['columns'] ?? [], $res['rows'] ?? []);
        }

        private function _bridgeCall(string $mode, string $sql, array $bindings): ?array
        {
            $py = <<<'PY'
import json, re, sqlite3, sys
payload = json.loads(sys.stdin.read())
db_path = payload["path"]
mode = payload["mode"]
sql = payload["sql"]
bindings = payload["bindings"]
conn = sqlite3.connect(db_path, timeout=5.0)
try:
    cur = conn.cursor()
    if mode == "exec":
        conn.executescript(sql)
        conn.commit()
        print(json.dumps({"ok": True, "columns": [], "rows": [], "last_id": cur.lastrowid or 0, "changes": conn.total_changes}))
    else:
        if mode == "prepared":
            named = {}
            pos_vals = []
            if any(k.isdigit() for k in bindings.keys()):
                for i in sorted((int(k) for k in bindings.keys())):
                    pos_vals.append(bindings[str(i)])
                cur.execute(sql, pos_vals)
            else:
                for k, v in bindings.items():
                    clean_k = k[1:] if k.startswith(":") else k
                    named[clean_k] = v
                cur.execute(sql, named)
        else:
            cur.execute(sql)
        cols = [d[0] for d in (cur.description or [])]
        rows = [list(r) for r in cur.fetchall()] if cur.description else []
        conn.commit()
        print(json.dumps({"ok": True, "columns": cols, "rows": rows, "last_id": cur.lastrowid or 0, "changes": cur.rowcount if cur.rowcount >= 0 else 0}))
except Exception as e:
    print(json.dumps({"ok": False, "error": str(e)}))
finally:
    conn.close()
PY;
            $payload = json_encode(['path' => $this->path, 'mode' => $mode, 'sql' => $sql, 'bindings' => $bindings]);
            $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
            $proc = proc_open(['python3', '-c', $py], $spec, $pipes);
            if (!is_resource($proc)) {
                $this->lastError = 'Failed to invoke python3 sqlite3 bridge';
                $this->lastErrorCode = 1;
                return null;
            }
            fwrite($pipes[0], (string)$payload);
            fclose($pipes[0]);
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $code = proc_close($proc);
            $decoded = json_decode((string)$stdout, true);
            if ($code !== 0 || !is_array($decoded) || empty($decoded['ok'])) {
                $this->lastError = (string)($decoded['error'] ?? $stderr ?: 'SQLite3 bridge error');
                $this->lastErrorCode = 1;
                return null;
            }
            $this->lastError = '';
            $this->lastErrorCode = 0;
            $this->lastInsertId = (int)($decoded['last_id'] ?? 0);
            $this->lastChanges = (int)($decoded['changes'] ?? 0);
            return $decoded;
        }
    }
}
PHP;
}

if (!class_exists('SQLite3', false)) {
    $polyfillFile = tempnam(sys_get_temp_dir(), 'pq_sqlite_polyfill_');
    file_put_contents($polyfillFile, getSqlite3PolyfillCode());
    require_once $polyfillFile;
    @unlink($polyfillFile);
}

// ---------------------------------------------------------------------------
// Test Runner Helpers
// ---------------------------------------------------------------------------
final class TestRunner
{
    public int $passed = 0;
    public int $failed = 0;
    /** @var list<string> */
    public array $failures = [];

    public function assertTrue(bool $cond, string $label, string $detail = ''): void
    {
        if ($cond) {
            $this->passed++;
            echo "[PASS] {$label}\n";
        } else {
            $this->failed++;
            $msg = $detail !== '' ? "{$label} ({$detail})" : $label;
            $this->failures[] = $msg;
            echo "[FAIL] {$msg}\n";
        }
    }

    public function assertSame(mixed $expected, mixed $actual, string $label): void
    {
        $ok = ($expected === $actual);
        $detail = $ok ? '' : ('expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
        $this->assertTrue($ok, $label, $detail);
    }

    public function assertContains(string $needle, string $haystack, string $label): void
    {
        $this->assertTrue(str_contains($haystack, $needle), $label, "missing '{$needle}'");
    }

    public function assertNotContains(string $needle, string $haystack, string $label): void
    {
        $this->assertTrue(!str_contains($haystack, $needle), $label, "unexpected '{$needle}' found");
    }
}

function recursiveRmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        if ($item->isDir()) {
            @rmdir($item->getPathname());
        } else {
            @unlink($item->getPathname());
        }
    }
    @rmdir($dir);
}

function snapshotFile(string $path): array
{
    if (!is_file($path)) {
        return ['exists' => false];
    }
    return [
        'exists' => true,
        'size' => filesize($path),
        'mtime' => filemtime($path),
        'sha1' => sha1_file($path),
    ];
}

function findFreeTcpPort(): int
{
    $sock = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if (!$sock) {
        throw new RuntimeException("Could not allocate port: {$errstr}");
    }
    $name = stream_socket_get_name($sock, false);
    fclose($sock);
    $parts = explode(':', (string)$name);
    return (int)end($parts);
}

function copyPhpFilesToSandbox(string $srcRoot, string $dstRoot): void
{
    $skipDirs = ['.git', 'vendor', 'uploads', 'stickers', 'storage', 'tests'];
    $it = new RecursiveIteratorIterator(
        new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($srcRoot, FilesystemIterator::SKIP_DOTS),
            static function (SplFileInfo $current) use ($srcRoot, $skipDirs): bool {
                $rel = ltrim(str_replace($srcRoot, '', $current->getPathname()), DIRECTORY_SEPARATOR);
                $top = explode(DIRECTORY_SEPARATOR, $rel)[0] ?? '';
                if ($current->isDir() && in_array($top, $skipDirs, true)) {
                    return false;
                }
                return true;
            }
        )
    );
    foreach ($it as $file) {
        if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
            $rel = ltrim(str_replace($srcRoot, '', $file->getPathname()), DIRECTORY_SEPARATOR);
            $dest = $dstRoot . DIRECTORY_SEPARATOR . $rel;
            $parent = dirname($dest);
            if (!is_dir($parent)) {
                mkdir($parent, 0755, true);
            }
            copy($file->getPathname(), $dest);
        }
    }
}

/**
 * Send an HTTP request using stream sockets / HTTP wrapper (no ext-curl required).
 *
 * @param array<string,string> $headers
 * @return array{status:int, headers:array<string,string>, body:string}
 */
function httpRequest(string $method, string $url, array $headers = [], string $body = ''): array
{
    $headerLines = [];
    foreach ($headers as $k => $v) {
        $headerLines[] = $k . ': ' . $v;
    }
    $ctx = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headerLines),
            'content' => $body,
            'ignore_errors' => true,
            'timeout' => 20,
            'follow_location' => 0,
        ],
    ]);
    $rawBody = (string)@file_get_contents($url, false, $ctx);
    $respHeaders = $http_response_header ?? [];
    $status = 0;
    $parsedHeaders = [];
    foreach ($respHeaders as $idx => $line) {
        if ($idx === 0 && preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
            $status = (int)$m[1];
            continue;
        }
        $pos = strpos($line, ':');
        if ($pos !== false) {
            $name = strtolower(trim(substr($line, 0, $pos)));
            $val = trim(substr($line, $pos + 1));
            $parsedHeaders[$name] = isset($parsedHeaders[$name]) ? ($parsedHeaders[$name] . '; ' . $val) : $val;
        }
    }
    return ['status' => $status, 'headers' => $parsedHeaders, 'body' => $rawBody];
}

// ---------------------------------------------------------------------------
// Setup & Production DB Snapshot
// ---------------------------------------------------------------------------
$t = new TestRunner();

$prodDataDb = PQ_TEST_ROOT . '/data.db';
$prodStikerDb = PQ_TEST_ROOT . '/stiker.db';
$beforeDataDb = snapshotFile($prodDataDb);
$beforeStikerDb = snapshotFile($prodStikerDb);

$sandbox = sys_get_temp_dir() . '/pq_test_sandbox_' . bin2hex(random_bytes(6));
mkdir($sandbox, 0755, true);

$serverProc = null;
register_shutdown_function(static function () use (&$serverProc, $sandbox): void {
    if (is_resource($serverProc)) {
        @proc_terminate($serverProc);
        @proc_close($serverProc);
    }
    recursiveRmdir($sandbox);
});

echo "=== Postquily Automated Test Suite ===\n";

// ---------------------------------------------------------------------------
// 1. PHP Syntax Validation (`php -l`) for all PHP files
// ---------------------------------------------------------------------------
$phpFiles = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PQ_TEST_ROOT, FilesystemIterator::SKIP_DOTS));
foreach ($it as $file) {
    if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
        $path = $file->getPathname();
        if (str_contains($path, DIRECTORY_SEPARATOR . '.git' . DIRECTORY_SEPARATOR)) {
            continue;
        }
        $phpFiles[] = $path;
    }
}
sort($phpFiles);

$lintFailures = [];
foreach ($phpFiles as $filePath) {
    $cmd = [PHP_BINARY, '-l', $filePath];
    $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $rc = proc_close($proc);
    if ($rc !== 0) {
        $lintFailures[] = $filePath . ': ' . trim($out);
    }
}
$t->assertTrue(count($phpFiles) > 0 && empty($lintFailures), 'PHP syntax check (php -l) across ' . count($phpFiles) . ' files', implode('; ', $lintFailures));

// ---------------------------------------------------------------------------
// 2. Static Security & Frontend Alignment Assertions
// ---------------------------------------------------------------------------
$configCode = (string)file_get_contents(PQ_TEST_ROOT . '/includes/config.php');
$hookCode = (string)file_get_contents(PQ_TEST_ROOT . '/hook_sociabuzz.php');
$headerCode = (string)file_get_contents(PQ_TEST_ROOT . '/includes/header.php');
$footerCode = (string)file_get_contents(PQ_TEST_ROOT . '/includes/footer.php');
$profileCode = (string)file_get_contents(PQ_TEST_ROOT . '/profile/index.php');

$t->assertNotContains('GOCSPX-', $configCode, 'includes/config.php has no hardcoded Google secret (GOCSPX-)');
$t->assertTrue(preg_match('/[\'"]re_[A-Za-z0-9_]{8,}[\'"]/', $configCode) !== 1, 'includes/config.php has no hardcoded Resend key (re_*)');
$t->assertNotContains('sbwhook-', $configCode . "\n" . $hookCode, 'config.php and hook_sociabuzz.php have no hardcoded sbwhook- token');
$t->assertTrue(preg_match('/[\'"]rizalxd[\'"]/', $configCode) !== 1, 'includes/config.php has no plaintext rizalxd password');
$t->assertTrue(preg_match('/[\'"]silo[\'"]\s*,\s*[\'"]superadmin[\'"]/', $configCode) !== 1, 'includes/config.php has no plaintext silo password');

$t->assertContains('<meta name="csrf-token"', $headerCode, 'includes/header.php exposes <meta name="csrf-token">');
$t->assertContains('window.POSTQUILY_CSRF', $headerCode, 'includes/header.php exposes window.POSTQUILY_CSRF');
$t->assertContains('window.getCsrfToken', $headerCode, 'includes/header.php exposes window.getCsrfToken');
$t->assertContains('member/', $headerCode, 'includes/header.php desktop sidebar links to Member');
$t->assertContains('support/', $headerCode, 'includes/header.php desktop sidebar links to Support');
$t->assertContains('X-CSRF-Token', $footerCode, 'includes/footer.php sends X-CSRF-Token header');
$t->assertContains('csrf_token', $footerCode, 'includes/footer.php sends csrf_token in request payload');
$t->assertContains('X-CSRF-Token', $profileCode, 'profile/index.php sends X-CSRF-Token header');
$t->assertContains('csrf_token', $profileCode, 'profile/index.php sends csrf_token in request payload');

foreach (['like.php?', 'delete_post.php?', 'follow.php?', 'vote.php?', 'delete_comment.php?', 'bookmark.php?', 'repost.php?'] as $legacyGet) {
    $t->assertNotContains($legacyGet, $footerCode, "includes/footer.php no longer calls {$legacyGet} via GET");
}

// ---------------------------------------------------------------------------
// 3. Sandbox HTTP Tests (CSRF, Method Enforcement, api/test_smtp.php)
// ---------------------------------------------------------------------------
copyPhpFilesToSandbox(PQ_TEST_ROOT, $sandbox);

// Ensure sandbox does NOT have any .env unless configured cleanly for tests
file_put_contents($sandbox . '/.env', "APP_ENV=testing\nBRIDGE_SHARED_SECRET=test-bridge-secret\nSMTP_PASS=secret_smtp_pass_do_not_leak\n");

// Create test-only session bootstrapper inside the isolated temp sandbox
$sessionHelper = <<<'PHP'
<?php
require __DIR__ . '/includes/config.php';
$role = ($_GET['role'] ?? 'user') === 'superadmin' ? 'superadmin' : 'user';
$username = $role === 'superadmin' ? 'testadmin' : 'testuser';
$uid = (int)$db->querySingle("SELECT id FROM users WHERE username = '" . SQLite3::escapeString($username) . "'");
if ($uid <= 0) {
    $ins = $db->prepare('INSERT INTO users (username, email, password, role, is_active) VALUES (:u, :e, :p, :r, 1)');
    $ins->bindValue(':u', $username, SQLITE3_TEXT);
    $ins->bindValue(':e', $username . '@example.test', SQLITE3_TEXT);
    $ins->bindValue(':p', password_hash('TestPass123!', PASSWORD_DEFAULT), SQLITE3_TEXT);
    $ins->bindValue(':r', $role, SQLITE3_TEXT);
    $ins->execute();
    $uid = (int)$db->querySingle("SELECT id FROM users WHERE username = '" . SQLite3::escapeString($username) . "'");
}
// Ensure a target user + post + poll exist for positive POST tests
$targetId = (int)$db->querySingle("SELECT id FROM users WHERE username = 'targetuser'");
if ($targetId <= 0) {
    $db->exec("INSERT INTO users (username, email, password, role, is_active) VALUES ('targetuser', 'target@example.test', 'x', 'user', 1)");
    $targetId = (int)$db->querySingle("SELECT id FROM users WHERE username = 'targetuser'");
}
$postId = (int)$db->querySingle("SELECT id FROM posts WHERE user_id = $uid LIMIT 1");
if ($postId <= 0) {
    $db->exec("INSERT INTO posts (user_id, content) VALUES ($uid, 'Sandbox test post')");
    $postId = (int)$db->querySingle("SELECT id FROM posts WHERE user_id = $uid ORDER BY id DESC LIMIT 1");
}
$pollId = (int)$db->querySingle("SELECT id FROM polls WHERE post_id = $postId LIMIT 1");
if ($pollId <= 0) {
    $db->exec("INSERT INTO polls (post_id, options) VALUES ($postId, '[\"Option A\",\"Option B\"]')");
    $pollId = (int)$db->querySingle("SELECT id FROM polls WHERE post_id = $postId LIMIT 1");
}
$_SESSION['user_id'] = $uid;
$_SESSION['username'] = $username;
$_SESSION['role'] = $role;
$_SESSION['is_active'] = 1;
header('Content-Type: application/json');
echo json_encode([
    'csrf' => getCsrfToken(),
    'user_id' => $uid,
    'target_id' => $targetId,
    'post_id' => $postId,
    'poll_id' => $pollId,
]);
PHP;
file_put_contents($sandbox . '/_test_session.php', $sessionHelper);

$port = findFreeTcpPort();
$serverCmd = [PHP_BINARY];
if (!extension_loaded('sqlite3')) {
    $prependPath = $sandbox . '/_sqlite3_prepend.php';
    file_put_contents($prependPath, getSqlite3PolyfillCode());
    $serverCmd[] = '-d';
    $serverCmd[] = 'auto_prepend_file=' . $prependPath;
}
$serverCmd[] = '-S';
$serverCmd[] = '127.0.0.1:' . $port;
$serverCmd[] = '-t';
$serverCmd[] = $sandbox;

$serverProc = proc_open($serverCmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $serverPipes);
fclose($serverPipes[0]);
stream_set_blocking($serverPipes[1], false);
stream_set_blocking($serverPipes[2], false);

$baseUrl = 'http://127.0.0.1:' . $port;
$ready = false;
for ($i = 0; $i < 40; $i++) {
    $probe = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
    if ($probe) {
        fclose($probe);
        $ready = true;
        break;
    }
    usleep(50000);
}
$t->assertTrue($ready, 'Sandbox PHP HTTP server started on 127.0.0.1:' . $port);

if ($ready) {
    // Obtain authenticated session cookie + CSRF token
    $authRes = httpRequest('GET', $baseUrl . '/_test_session.php?role=user');
    $authData = json_decode($authRes['body'], true) ?: [];
    $setCookie = $authRes['headers']['set-cookie'] ?? '';
    $cookie = '';
    if (preg_match('/PHPSESSID=[^;]+/', $setCookie, $cm)) {
        $cookie = $cm[0];
    }
    $csrf = (string)($authData['csrf'] ?? '');
    $t->assertTrue($cookie !== '' && $csrf !== '', 'Sandbox session & CSRF token established');

    $endpoints = [
        'api/like.php' => ['like_post' => (string)($authData['post_id'] ?? 1)],
        'api/delete_post.php' => ['post_id' => (string)($authData['post_id'] ?? 1)],
        'api/follow.php' => ['follow_user' => (string)($authData['target_id'] ?? 2)],
        'api/vote.php' => ['poll_id' => (string)($authData['poll_id'] ?? 1), 'option_index' => '0'],
        'api/settings.php' => ['action' => 'mls', 'value' => '1'],
        'api/send_error_report.php' => ['detail' => 'test error report'],
    ];

    foreach ($endpoints as $ep => $params) {
        // 1) GET must be rejected (405)
        $getRes = httpRequest('GET', $baseUrl . '/' . $ep . '?' . http_build_query($params), ['Cookie' => $cookie]);
        $getJson = json_decode($getRes['body'], true);
        $t->assertSame(405, $getRes['status'], "{$ep} rejects GET with 405");
        $t->assertTrue(is_array($getJson) && (($getJson['success'] ?? null) === false || ($getJson['status'] ?? null) === 'error'), "{$ep} GET response indicates error JSON");

        // 2) POST without CSRF token must be rejected (403)
        $noCsrfRes = httpRequest(
            'POST',
            $baseUrl . '/' . $ep,
            ['Cookie' => $cookie, 'Content-Type' => 'application/x-www-form-urlencoded'],
            http_build_query($params)
        );
        $t->assertSame(403, $noCsrfRes['status'], "{$ep} rejects POST without CSRF token with 403");

        // 3) POST with invalid CSRF token must be rejected (403)
        $badCsrfRes = httpRequest(
            'POST',
            $baseUrl . '/' . $ep,
            ['Cookie' => $cookie, 'Content-Type' => 'application/x-www-form-urlencoded', 'X-CSRF-Token' => 'invalid_token_123'],
            http_build_query($params + ['csrf_token' => 'invalid_token_123'])
        );
        $t->assertSame(403, $badCsrfRes['status'], "{$ep} rejects POST with invalid CSRF token with 403");
    }

    // Verify valid POST + X-CSRF-Token / csrf_token succeeds on mutating endpoints
    $likeOk = httpRequest(
        'POST',
        $baseUrl . '/api/like.php',
        ['Cookie' => $cookie, 'Content-Type' => 'application/x-www-form-urlencoded', 'X-CSRF-Token' => $csrf],
        http_build_query(['like_post' => (string)$authData['post_id']])
    );
    $likeJson = json_decode($likeOk['body'], true);
    $t->assertSame(200, $likeOk['status'], 'api/like.php accepts valid POST + X-CSRF-Token header');
    $t->assertSame('liked', $likeJson['status'] ?? null, 'api/like.php toggles like state cleanly');

    $followOk = httpRequest(
        'POST',
        $baseUrl . '/api/follow.php',
        ['Cookie' => $cookie, 'Content-Type' => 'application/x-www-form-urlencoded'],
        http_build_query(['follow_user' => (string)$authData['target_id'], 'csrf_token' => $csrf])
    );
    $followJson = json_decode($followOk['body'], true);
    $t->assertSame(200, $followOk['status'], 'api/follow.php accepts valid POST + csrf_token body');
    $t->assertSame('followed', $followJson['status'] ?? null, 'api/follow.php toggles follow state cleanly');

    $voteOk = httpRequest(
        'POST',
        $baseUrl . '/api/vote.php',
        ['Cookie' => $cookie, 'Content-Type' => 'application/x-www-form-urlencoded', 'X-CSRF-Token' => $csrf],
        http_build_query(['poll_id' => (string)$authData['poll_id'], 'option_index' => '0', 'csrf_token' => $csrf])
    );
    $voteJson = json_decode($voteOk['body'], true);
    $t->assertSame(200, $voteOk['status'], 'api/vote.php accepts valid POST + CSRF');
    $t->assertSame(true, $voteJson['success'] ?? null, 'api/vote.php records poll vote');

    $settingsOk = httpRequest(
        'POST',
        $baseUrl . '/api/settings.php',
        ['Cookie' => $cookie, 'Content-Type' => 'application/x-www-form-urlencoded', 'X-CSRF-Token' => $csrf],
        http_build_query(['action' => 'mls', 'value' => '1', 'csrf_token' => $csrf])
    );
    $settingsJson = json_decode($settingsOk['body'], true);
    $t->assertSame(200, $settingsOk['status'], 'api/settings.php accepts valid POST + CSRF');
    $t->assertSame(true, $settingsJson['success'] ?? null, 'api/settings.php updates setting');

    $delOk = httpRequest(
        'POST',
        $baseUrl . '/api/delete_post.php',
        ['Cookie' => $cookie, 'Content-Type' => 'application/x-www-form-urlencoded', 'X-CSRF-Token' => $csrf],
        http_build_query(['post_id' => (string)$authData['post_id'], 'csrf_token' => $csrf])
    );
    $delJson = json_decode($delOk['body'], true);
    $t->assertSame(200, $delOk['status'], 'api/delete_post.php accepts valid POST + CSRF');
    $t->assertSame('deleted', $delJson['status'] ?? null, 'api/delete_post.php deletes post');

    // api/test_smtp.php unauthenticated & non-superadmin checks + SMTP_PASS non-exposure
    $smtpUnauthGet = httpRequest('GET', $baseUrl . '/api/test_smtp.php');
    $t->assertTrue($smtpUnauthGet['status'] === 401 || $smtpUnauthGet['status'] === 405, 'api/test_smtp.php rejects unauthenticated GET (' . $smtpUnauthGet['status'] . ')');
    $t->assertNotContains('secret_smtp_pass_do_not_leak', $smtpUnauthGet['body'], 'api/test_smtp.php GET does not leak SMTP_PASS');

    $smtpUnauthPost = httpRequest('POST', $baseUrl . '/api/test_smtp.php');
    $t->assertSame(401, $smtpUnauthPost['status'], 'api/test_smtp.php rejects unauthenticated POST with 401');
    $t->assertNotContains('secret_smtp_pass_do_not_leak', $smtpUnauthPost['body'], 'api/test_smtp.php unauthenticated POST does not leak SMTP_PASS');

    $smtpUserPost = httpRequest(
        'POST',
        $baseUrl . '/api/test_smtp.php',
        ['Cookie' => $cookie, 'X-CSRF-Token' => $csrf],
        http_build_query(['csrf_token' => $csrf])
    );
    $t->assertSame(403, $smtpUserPost['status'], 'api/test_smtp.php rejects non-superadmin POST with 403');
    $t->assertNotContains('SMTP_PASS', file_get_contents(PQ_TEST_ROOT . '/api/test_smtp.php'), 'api/test_smtp.php source code never references SMTP_PASS');

    // api/support_submit.php method, CSRF, validation, and valid POST checks
    $supGet = httpRequest('GET', $baseUrl . '/api/support_submit.php', ['Cookie' => $cookie]);
    $t->assertSame(405, $supGet['status'], 'api/support_submit.php rejects GET with 405');

    $supNoCsrf = httpRequest(
        'POST',
        $baseUrl . '/api/support_submit.php',
        ['Cookie' => $cookie, 'Content-Type' => 'application/json'],
        json_encode(['name' => 'Tester', 'message' => 'Halo'])
    );
    $t->assertSame(403, $supNoCsrf['status'], 'api/support_submit.php rejects POST without CSRF token with 403');

    $supOk = httpRequest(
        'POST',
        $baseUrl . '/api/support_submit.php',
        ['Cookie' => $cookie, 'Content-Type' => 'application/json', 'X-CSRF-Token' => $csrf],
        json_encode(['name' => 'Tester', 'message' => 'Semangat!'])
    );
    $supJson = json_decode($supOk['body'], true);
    $t->assertSame(200, $supOk['status'], 'api/support_submit.php accepts valid POST + X-CSRF-Token');
    $t->assertSame(true, $supJson['success'] ?? null, 'api/support_submit.php records support submission');

    // End-to-end HTTP multipart upload validation tests against sandbox index.php
    $buildMultipartPost = static function (string $boundary, string $csrfTok, string $filename, string $contentType, string $binary): string {
        return "--{$boundary}\r\n"
            . "Content-Disposition: form-data; name=\"csrf_token\"\r\n\r\n{$csrfTok}\r\n"
            . "--{$boundary}\r\n"
            . "Content-Disposition: form-data; name=\"create_post\"\r\n\r\n1\r\n"
            . "--{$boundary}\r\n"
            . "Content-Disposition: form-data; name=\"content\"\r\n\r\nUpload test {$filename}\r\n"
            . "--{$boundary}\r\n"
            . "Content-Disposition: form-data; name=\"post_images[]\"; filename=\"{$filename}\"\r\n"
            . "Content-Type: {$contentType}\r\n\r\n"
            . $binary . "\r\n"
            . "--{$boundary}--\r\n";
    };

    $tmpDir = sys_get_temp_dir() . '/pq_up_' . bin2hex(random_bytes(4));
    @mkdir($tmpDir, 0755, true);
    $validJpg = $tmpDir . '/valid.jpg';
    $validPng = $tmpDir . '/valid.png';
    $imJ = imagecreatetruecolor(8, 8);
    imagejpeg($imJ, $validJpg, 85);
    imagedestroy($imJ);
    $imP = imagecreatetruecolor(8, 8);
    imagepng($imP, $validPng);
    imagedestroy($imP);
    $validJpgBytes = (string)file_get_contents($validJpg);
    $validPngBytes = (string)file_get_contents($validPng);
    $fakeJpgBytes = "\xFF\xD8\xFF\xE0<?php system(\$_GET['c']); ?>";

    $b1 = '----pqB' . bin2hex(random_bytes(4));
    $r1 = httpRequest('POST', $baseUrl . '/index.php', ['Cookie' => $cookie, 'Content-Type' => 'multipart/form-data; boundary=' . $b1], $buildMultipartPost($b1, $csrf, 'evil.jpg.php', 'image/jpeg', $validJpgBytes));
    $t->assertSame(200, $r1['status'], 'index.php rejects double extension evil.jpg.php without creating post');
    $t->assertContains('tidak diizinkan', $r1['body'], 'index.php reports disallowed extension for evil.jpg.php');

    $b2 = '----pqB' . bin2hex(random_bytes(4));
    $r2 = httpRequest('POST', $baseUrl . '/index.php', ['Cookie' => $cookie, 'Content-Type' => 'multipart/form-data; boundary=' . $b2], $buildMultipartPost($b2, $csrf, 'shell.php.jpg', 'image/jpeg', $validJpgBytes));
    $t->assertSame(200, $r2['status'], 'index.php rejects intermediate .php segment shell.php.jpg');
    $t->assertContains('ekstensi berbahaya', $r2['body'], 'index.php reports dangerous extension segment for shell.php.jpg');

    $b3 = '----pqB' . bin2hex(random_bytes(4));
    $r3 = httpRequest('POST', $baseUrl . '/index.php', ['Cookie' => $cookie, 'Content-Type' => 'multipart/form-data; boundary=' . $b3], $buildMultipartPost($b3, $csrf, 'fake.jpg', 'image/jpeg', $fakeJpgBytes));
    $t->assertSame(200, $r3['status'], 'index.php rejects fake JPEG magic bytes with PHP payload');
    $t->assertContains('bukan gambar asli', $r3['body'], 'index.php detects fake JPEG payload via getimagesize/magic verification');

    $b4 = '----pqB' . bin2hex(random_bytes(4));
    $r4 = httpRequest('POST', $baseUrl . '/index.php', ['Cookie' => $cookie, 'Content-Type' => 'multipart/form-data; boundary=' . $b4], $buildMultipartPost($b4, $csrf, 'trick.jpg', 'image/jpeg', $validPngBytes));
    $t->assertSame(200, $r4['status'], 'index.php rejects PNG disguised with .jpg extension');
    $t->assertContains('tidak cocok', $r4['body'], 'index.php detects extension vs MIME format mismatch');

    $b5 = '----pqB' . bin2hex(random_bytes(4));
    $r5 = httpRequest('POST', $baseUrl . '/index.php', ['Cookie' => $cookie, 'Content-Type' => 'multipart/form-data; boundary=' . $b5], $buildMultipartPost($b5, $csrf, 'photo.JPG', 'image/jpeg', $validJpgBytes));
    $t->assertSame(302, $r5['status'], 'index.php accepts genuine uppercase .JPG photo and redirects cleanly');
    $savedSandJpgs = glob($sandbox . '/uploads/*.jpg') ?: [];
    $t->assertTrue(count($savedSandJpgs) >= 1, 'Genuine .JPG is re-encoded and saved inside sandbox uploads/');

    @unlink($validJpg);
    @unlink($validPng);
    @rmdir($tmpDir);

    // Verify logged-in Public Chat & DM render chat window + composer form cleanly
    $chatPageResp = httpRequest('GET', $baseUrl . '/chat/index.php', ['Cookie' => $cookie]);
    $t->assertSame(200, $chatPageResp['status'], 'GET /chat/index.php returns HTTP 200 when logged in');
    $t->assertContains('id="chatWindow"', $chatPageResp['body'], 'Public Chat renders #chatWindow');
    $t->assertContains('id="chatComposerWrap"', $chatPageResp['body'], 'Public Chat renders #chatComposerWrap input area');

    $dmPageResp = httpRequest('GET', $baseUrl . '/dm/index.php?with=targetuser', ['Cookie' => $cookie]);
    $t->assertSame(200, $dmPageResp['status'], 'GET /dm/index.php?with=targetuser returns HTTP 200 when logged in');
    $t->assertContains('id="chatWindow"', $dmPageResp['body'], 'DM renders #chatWindow');
    $t->assertContains('id="dmSendForm"', $dmPageResp['body'], 'DM renders #dmSendForm input area');

    // Factions HTTP checks inside live sandbox server
    $factionsPageRes = httpRequest('GET', $baseUrl . '/factions/', ['Cookie' => $cookie]);
    $t->assertSame(200, $factionsPageRes['status'], 'GET /factions/ returns HTTP 200');
    $t->assertContains('Factions Hub', $factionsPageRes['body'], 'GET /factions/ renders Factions Hub');

    $vanguardPageRes = httpRequest('GET', $baseUrl . '/factions/view.php?slug=vanguard&tab=chat', ['Cookie' => $cookie]);
    $t->assertSame(200, $vanguardPageRes['status'], 'GET /factions/view.php?slug=vanguard returns HTTP 200');
    $t->assertContains('Vanguard', $vanguardPageRes['body'], 'GET /factions/view.php?slug=vanguard renders Vanguard faction hub');
    $t->assertNotContains('id="factionChatWindow"', $vanguardPageRes['body'], 'Non-member cannot view chat window on /factions/view.php?slug=vanguard&tab=chat');
    $t->assertContains('id="memberListContainer"', $vanguardPageRes['body'], 'Non-member sees members directory on /factions/view.php?slug=vanguard');

    $pollNonMem = httpRequest('GET', $baseUrl . '/api/factions.php?action=poll_messages&faction_id=1&topic_id=1', ['Cookie' => $cookie]);
    $t->assertSame(403, $pollNonMem['status'], 'Non-member GET poll_messages returns 403');
    $membersNonMem = httpRequest('GET', $baseUrl . '/api/factions.php?action=members&faction_id=1', ['Cookie' => $cookie]);
    $t->assertSame(200, $membersNonMem['status'], 'Non-member GET members returns 200');

    $factionsApiUnauth = httpRequest('POST', $baseUrl . '/api/factions.php', ['Content-Type' => 'application/json'], json_encode(['action' => 'create_faction']));
    $t->assertSame(401, $factionsApiUnauth['status'], 'POST /api/factions.php rejects unauthenticated request with 401');

    $factionsApiJoin = httpRequest('POST', $baseUrl . '/api/factions.php', ['Cookie' => $cookie, 'Content-Type' => 'application/json', 'X-CSRF-Token' => $csrf], json_encode(['action' => 'join_faction', 'faction_id' => 1, 'csrf_token' => $csrf]));
    $t->assertSame(200, $factionsApiJoin['status'], 'POST /api/factions.php join_faction accepts valid authenticated + CSRF request');

    $vanguardJoinedRes = httpRequest('GET', $baseUrl . '/factions/view.php?slug=vanguard', ['Cookie' => $cookie]);
    $t->assertContains('id="factionChatWindow"', $vanguardJoinedRes['body'], 'Joined member can access #factionChatWindow on /factions/view.php?slug=vanguard');

    // Admin / superadmin can access all faction tabs & chat without joining
    $adminAuthRes = httpRequest('GET', $baseUrl . '/_test_session.php?role=superadmin');
    $adminSetCookie = $adminAuthRes['headers']['set-cookie'] ?? '';
    $adminCookie = preg_match('/^([^;]+)/', $adminSetCookie, $acm) ? $acm[1] : '';
    $adminVanguard = httpRequest('GET', $baseUrl . '/factions/view.php?slug=vanguard&tab=chat', ['Cookie' => $adminCookie]);
    $t->assertContains('id="factionChatWindow"', $adminVanguard['body'], 'Superadmin can access #factionChatWindow without joining');
    $adminPoll = httpRequest('GET', $baseUrl . '/api/factions.php?action=poll_messages&faction_id=1&topic_id=1', ['Cookie' => $adminCookie]);
    $t->assertSame(200, $adminPoll['status'], 'Superadmin GET poll_messages returns 200 without joining');
    $adminPollJson = json_decode($adminPoll['body'], true);
    $t->assertTrue(is_array($adminPollJson) && isset($adminPollJson['sig']), 'poll_messages response includes topic state signature sig');
    $adminPollFast = httpRequest('GET', $baseUrl . '/api/factions.php?action=poll_messages&faction_id=1&topic_id=1&since_id=999999&sig=' . urlencode((string)($adminPollJson['sig'] ?? '')), ['Cookie' => $adminCookie]);
    $t->assertSame(200, $adminPollFast['status'], 'poll_messages fast-path returns 200');
    $adminPollFastJson = json_decode($adminPollFast['body'], true);
    $t->assertSame(true, $adminPollFastJson['unchanged'] ?? null, 'poll_messages fast-path short-circuits with unchanged=true');
    $t->assertSame([], $adminPollFastJson['items'] ?? null, 'poll_messages fast-path returns empty items array');

    $vanguardQuestsRes = httpRequest('GET', $baseUrl . '/factions/view.php?slug=vanguard&tab=quests', ['Cookie' => $cookie]);
    $t->assertSame(200, $vanguardQuestsRes['status'], 'Joined member GET /factions/view.php?slug=vanguard&tab=quests returns 200');
    $t->assertContains('Lemari Trofi Mingguan', $vanguardQuestsRes['body'], 'Misi & FCP tab renders Lemari Trofi Mingguan section');

    // Leaderboard HTTP checks across all 5 boards
    $lbQl = httpRequest('GET', $baseUrl . '/leaderboard/', ['Cookie' => $cookie]);
    $t->assertSame(200, $lbQl['status'], 'GET /leaderboard/ returns HTTP 200');
    $t->assertContains('Top QL', $lbQl['body'], 'Leaderboard renders Top QL board');
    $t->assertNotContains('Leaderboard — Postquily', $lbQl['body'], 'Leaderboard top bar uses clean "Leaderboard" title without suffix');
    $lbSrc = (string)file_get_contents(PQ_TEST_ROOT . '/leaderboard/index.php');
    $t->assertNotContains('box-shadow', $lbSrc, 'Leaderboard stays minimalist without glowing box-shadows');
    $lbQle = httpRequest('GET', $baseUrl . '/leaderboard/?tab=qle', ['Cookie' => $cookie]);
    $t->assertSame(200, $lbQle['status'], 'GET /leaderboard/?tab=qle returns HTTP 200');
    $t->assertContains('Top QLE', $lbQle['body'], 'Leaderboard renders Top QLE board');
    $lbStreak = httpRequest('GET', $baseUrl . '/leaderboard/?tab=streak', ['Cookie' => $cookie]);
    $t->assertSame(200, $lbStreak['status'], 'GET /leaderboard/?tab=streak returns HTTP 200');
    $t->assertContains('Streak Check-in', $lbStreak['body'], 'Leaderboard renders Streak Check-in board');
    $lbWeekly = httpRequest('GET', $baseUrl . '/leaderboard/?tab=fcp_weekly', ['Cookie' => $cookie]);
    $t->assertSame(200, $lbWeekly['status'], 'GET /leaderboard/?tab=fcp_weekly returns HTTP 200');
    $t->assertNotContains('Tanpa Log', $lbWeekly['body'], 'FCP Mingguan omits "Tanpa Log" pill suffix');
    $t->assertNotContains('id="yearlyLogSection"', $lbWeekly['body'], 'FCP Mingguan does not render yearly log section');
    $lbYearly = httpRequest('GET', $baseUrl . '/leaderboard/?tab=fcp_yearly&year=2026', ['Cookie' => $cookie]);
    $t->assertSame(200, $lbYearly['status'], 'GET /leaderboard/?tab=fcp_yearly&year=2026 returns HTTP 200');
    $t->assertContains('Tahun (2026+)', $lbYearly['body'], 'FCP Tahunan renders 2026+ year switcher');
    $t->assertNotContains('Log Arsip', $lbYearly['body'], 'FCP Tahunan omits "Log Arsip" wording');
    $t->assertNotContains('Arsip Log', $lbYearly['body'], 'FCP Tahunan omits "Arsip Log" wording');
    $t->assertNotContains('Log Tercatat', $lbYearly['body'], 'FCP Tahunan omits "Log Tercatat" wording');
    $t->assertNotContains('Log FCP Tahunan', $lbYearly['body'], 'FCP Tahunan omits bottom "Log FCP Tahunan" section');

    @proc_terminate($serverProc);
    @proc_close($serverProc);
    $serverProc = null;
}

// ---------------------------------------------------------------------------
// 4. Unit & Integration Tests Against Isolated Temp SQLite DB
// ---------------------------------------------------------------------------
require_once PQ_TEST_ROOT . '/includes/laman_bridge.php';
require_once PQ_TEST_ROOT . '/includes/functions.php';

// 4a. fetchLinkMeta() SSRF protection
$probeSock = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
$probePort = 0;
if ($probeSock) {
    $name = stream_socket_get_name($probeSock, false);
    $parts = explode(':', (string)$name);
    $probePort = (int)end($parts);
    stream_set_blocking($probeSock, false);
}

$ssrfTargets = [
    'http://127.0.0.1/',
    'http://169.254.169.254/latest/meta-data/',
    'http://localhost/admin',
    'http://10.0.0.1/',
    'http://[::1]/',
];
if ($probePort > 0) {
    $ssrfTargets[] = 'http://127.0.0.1:' . $probePort . '/';
}
foreach ($ssrfTargets as $ssrfUrl) {
    $meta = fetchLinkMeta($ssrfUrl);
    $t->assertSame('', $meta['title'], "fetchLinkMeta rejects private/loopback URL ({$ssrfUrl}) - empty title");
    $t->assertSame('', $meta['description'], "fetchLinkMeta rejects private/loopback URL ({$ssrfUrl}) - empty description");
    $t->assertSame('', $meta['image'], "fetchLinkMeta rejects private/loopback URL ({$ssrfUrl}) - empty image");
}
if ($probeSock) {
    $accepted = @stream_socket_accept($probeSock, 0);
    $t->assertTrue($accepted === false, 'fetchLinkMeta made zero TCP connections to loopback listener');
    if (is_resource($accepted)) {
        fclose($accepted);
    }
    fclose($probeSock);
}

// 4b. submitAppeal() does NOT auto-approve "tolong"
$appealDb = new SQLite3(':memory:');
$appealDb->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT, is_active INTEGER DEFAULT 1, violation_count INTEGER DEFAULT 0)');
$appealDb->exec('CREATE TABLE appeals (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, reason TEXT, status TEXT DEFAULT "pending", admin_note TEXT DEFAULT "", created_at DATETIME DEFAULT CURRENT_TIMESTAMP, processed_at TEXT DEFAULT "")');
$appealDb->exec("INSERT INTO users (id, username, is_active, violation_count) VALUES (1, 'suspended_user', 0, 3)");

$appealResult = submitAppeal($appealDb, 1, 'tolong kembalikan akun saya segera');
$t->assertTrue($appealResult === true, 'submitAppeal records appeal');
$appealRow = $appealDb->querySingle('SELECT status, admin_note FROM appeals WHERE user_id = 1', true);
$userRow = $appealDb->querySingle('SELECT is_active, violation_count FROM users WHERE id = 1', true);
$t->assertSame('pending', $appealRow['status'] ?? null, 'submitAppeal keeps appeal with "tolong" in pending status');
$t->assertSame(0, (int)($userRow['is_active'] ?? -1), 'submitAppeal does NOT unsuspend user when reason contains "tolong"');
$t->assertSame(3, (int)($userRow['violation_count'] ?? -1), 'submitAppeal does NOT reset violation_count');
$appealDb->close();

// 4c. laman_bridge.php HMAC signature generation & verification
$hmacSubprocessScript = $sandbox . '/_test_hmac.php';
$hmacCode = <<<'PHP'
<?php
putenv('BRIDGE_SHARED_SECRET=test_hmac_secret_abc123');
putenv('LAMANKITA_ORDER_URL=http://127.0.0.1:19999');

if (!function_exists('curl_init')) {
    $GLOBALS['_captured_curl'] = ['url' => '', 'headers' => [], 'body' => ''];
    function curl_init(string $url = '') {
        $GLOBALS['_captured_curl']['url'] = $url;
        return new stdClass();
    }
    function curl_setopt_array($ch, array $opts): bool {
        if (isset($opts[CURLOPT_HTTPHEADER])) {
            $GLOBALS['_captured_curl']['headers'] = $opts[CURLOPT_HTTPHEADER];
        }
        if (isset($opts[CURLOPT_POSTFIELDS])) {
            $GLOBALS['_captured_curl']['body'] = (string)$opts[CURLOPT_POSTFIELDS];
        }
        return true;
    }
    function curl_exec($ch) { return '{"success":true}'; }
    function curl_close($ch): void {}
    if (!defined('CURLOPT_POST')) define('CURLOPT_POST', 47);
    if (!defined('CURLOPT_RETURNTRANSFER')) define('CURLOPT_RETURNTRANSFER', 19913);
    if (!defined('CURLOPT_CONNECTTIMEOUT')) define('CURLOPT_CONNECTTIMEOUT', 78);
    if (!defined('CURLOPT_TIMEOUT')) define('CURLOPT_TIMEOUT', 13);
    if (!defined('CURLOPT_FOLLOWLOCATION')) define('CURLOPT_FOLLOWLOCATION', 52);
    if (!defined('CURLOPT_SSL_VERIFYPEER')) define('CURLOPT_SSL_VERIFYPEER', 64);
    if (!defined('CURLOPT_SSL_VERIFYHOST')) define('CURLOPT_SSL_VERIFYHOST', 81);
    if (!defined('CURLOPT_HTTPHEADER')) define('CURLOPT_HTTPHEADER', 10023);
    if (!defined('CURLOPT_POSTFIELDS')) define('CURLOPT_POSTFIELDS', 10015);
}

require __DIR__ . '/includes/laman_bridge.php';

$tmpDb = new SQLite3(':memory:');
$tmpDb->exec('CREATE TABLE settings (key TEXT PRIMARY KEY, value TEXT)');

if (function_exists('curl_init') && !isset($GLOBALS['_captured_curl'])) {
    $sock = stream_socket_server('tcp://127.0.0.1:0');
    $name = stream_socket_get_name($sock, false);
    $port = (int)substr($name, strrpos($name, ':') + 1);
    putenv('LAMANKITA_ORDER_URL=http://127.0.0.1:' . $port);
    // Run registerPostquilyPlaceShare in a child php call or non-blocking accept
    $childCode = sprintf(
        'putenv("BRIDGE_SHARED_SECRET=test_hmac_secret_abc123"); putenv("LAMANKITA_ORDER_URL=http://127.0.0.1:%d"); require %s; registerPostquilyPlaceShare(["restaurant_id"=>5,"slug"=>"warung-test"], 42, "tester", "Halo", null);',
        $port,
        var_export(__DIR__ . '/includes/laman_bridge.php', true)
    );
    $p = proc_open([PHP_BINARY, '-r', $childCode], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    fclose($pipes[0]);
    $conn = @stream_socket_accept($sock, 3);
    $rawReq = '';
    if ($conn) {
        $rawReq = (string)fread($conn, 8192);
        fwrite($conn, "HTTP/1.1 200 OK\r\nContent-Length: 2\r\n\r\nOK");
        fclose($conn);
    }
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($p);
    fclose($sock);
    [$rawHead, $rawBody] = array_pad(explode("\r\n\r\n", $rawReq, 2), 2, '');
    $hdrs = explode("\r\n", $rawHead);
    echo json_encode(['headers' => $hdrs, 'body' => $rawBody]);
} else {
    registerPostquilyPlaceShare(['restaurant_id' => 5, 'slug' => 'warung-test'], 42, 'tester', 'Halo', $tmpDb);
    echo json_encode($GLOBALS['_captured_curl']);
}
PHP;
file_put_contents($hmacSubprocessScript, $hmacCode);

$hmacCmd = [PHP_BINARY];
if (!extension_loaded('sqlite3')) {
    $hmacCmd[] = '-d';
    $hmacCmd[] = 'auto_prepend_file=' . $sandbox . '/_sqlite3_prepend.php';
}
$hmacCmd[] = $hmacSubprocessScript;
$hmacProc = proc_open($hmacCmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $hmacPipes);
fclose($hmacPipes[0]);
$hmacOut = stream_get_contents($hmacPipes[1]);
fclose($hmacPipes[1]);
fclose($hmacPipes[2]);
proc_close($hmacProc);

$hmacData = json_decode((string)$hmacOut, true) ?: [];
$capturedHeaders = $hmacData['headers'] ?? [];
$capturedBody = (string)($hmacData['body'] ?? '');
$tsHeader = '';
$nonceHeader = '';
$sigHeader = '';
foreach ($capturedHeaders as $hLine) {
    if (stripos($hLine, 'X-Bridge-Timestamp:') === 0) {
        $tsHeader = trim(substr($hLine, strlen('X-Bridge-Timestamp:')));
    } elseif (stripos($hLine, 'X-Bridge-Nonce:') === 0) {
        $nonceHeader = trim(substr($hLine, strlen('X-Bridge-Nonce:')));
    } elseif (stripos($hLine, 'X-Bridge-Signature:') === 0) {
        $sigHeader = trim(substr($hLine, strlen('X-Bridge-Signature:')));
    }
}
$expectedSig = ($tsHeader !== '' && $nonceHeader !== '' && $capturedBody !== '')
    ? hash_hmac('sha256', $tsHeader . '.' . $nonceHeader . '.' . $capturedBody, 'test_hmac_secret_abc123')
    : '';
$t->assertTrue($tsHeader !== '' && $nonceHeader !== '' && $sigHeader !== '', 'laman_bridge.php generates X-Bridge-Timestamp, X-Bridge-Nonce, and X-Bridge-Signature headers');
$t->assertTrue($expectedSig !== '' && hash_equals($expectedSig, $sigHeader), 'laman_bridge.php sha256 HMAC signature verifies with BRIDGE_SHARED_SECRET');

// 4d. preloadPostsMeta() & renderPostHtml() against isolated temp SQLite DB
$renderDb = new SQLite3(':memory:');
$renderDb->exec('
    CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT, avatar_url TEXT DEFAULT "", role TEXT DEFAULT "user", is_premium INTEGER DEFAULT 0, ql_level INTEGER DEFAULT 1);
    CREATE TABLE posts (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, content TEXT, image_url TEXT DEFAULT "", sticker_path TEXT DEFAULT "", link_url TEXT DEFAULT "", link_title TEXT DEFAULT "", link_description TEXT DEFAULT "", link_image TEXT DEFAULT "", place_slug TEXT DEFAULT "", place_name TEXT DEFAULT "", place_address TEXT DEFAULT "", place_tagline TEXT DEFAULT "", place_price_range TEXT DEFAULT "", place_image TEXT DEFAULT "", created_at DATETIME DEFAULT CURRENT_TIMESTAMP);
    CREATE TABLE comments (id INTEGER PRIMARY KEY AUTOINCREMENT, post_id INTEGER, user_id INTEGER, parent_id INTEGER DEFAULT NULL, content TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP);
    CREATE TABLE likes (id INTEGER PRIMARY KEY AUTOINCREMENT, post_id INTEGER, user_id INTEGER);
    CREATE TABLE reposts (id INTEGER PRIMARY KEY AUTOINCREMENT, post_id INTEGER, user_id INTEGER);
    CREATE TABLE bookmarks (id INTEGER PRIMARY KEY AUTOINCREMENT, post_id INTEGER, user_id INTEGER);
    CREATE TABLE polls (id INTEGER PRIMARY KEY AUTOINCREMENT, post_id INTEGER, options TEXT, bar_color TEXT DEFAULT "#0d6efd");
    CREATE TABLE poll_votes (id INTEGER PRIMARY KEY AUTOINCREMENT, poll_id INTEGER, user_id INTEGER, option_index INTEGER);
    CREATE TABLE settings (key TEXT PRIMARY KEY, value TEXT);
');
$renderDb->exec("INSERT INTO users (id, username, role, ql_level) VALUES (1, 'alice', 'user', 2)");
$renderDb->exec("INSERT INTO posts (id, user_id, content) VALUES (10, 1, 'Hello <script>alert(1)</script> #testing')");
$renderDb->exec("INSERT INTO likes (post_id, user_id) VALUES (10, 1)");
$renderDb->exec("INSERT INTO comments (post_id, user_id, content) VALUES (10, 1, 'Nice post!')");
$renderDb->exec("INSERT INTO polls (id, post_id, options) VALUES (5, 10, '[\"Yes\",\"No\"]')");
$renderDb->exec("INSERT INTO poll_votes (poll_id, user_id, option_index) VALUES (5, 1, 0)");

if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    @session_start();
}
$_SESSION['user_id'] = 1;
$_SESSION['username'] = 'alice';
$_SESSION['role'] = 'user';
$_SESSION['csrf_token'] = 'test_render_csrf';

if (!function_exists('csrfField')) {
    function csrfField(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') . '">';
    }
}

$preloaded = preloadPostsMeta([10], 1, $renderDb);
$t->assertTrue(isset($preloaded[10]), 'preloadPostsMeta returns metadata keyed by post ID');
$t->assertSame(1, $preloaded[10]['like_count'] ?? -1, 'preloadPostsMeta aggregates like_count');
$t->assertSame(true, $preloaded[10]['is_liked'] ?? null, 'preloadPostsMeta detects current user is_liked');
$t->assertSame(1, $preloaded[10]['comment_count'] ?? -1, 'preloadPostsMeta aggregates comment_count');
$t->assertSame(true, $preloaded[10]['poll']['has_voted'] ?? null, 'preloadPostsMeta loads poll vote state');

$postRow = $renderDb->querySingle('SELECT posts.*, users.username, users.role, users.avatar_url, users.is_premium, COALESCE(users.ql_level, 1) AS ql_level FROM posts JOIN users ON posts.user_id = users.id WHERE posts.id = 10', true);
$renderedHtml = renderPostHtml($postRow, $renderDb, $preloaded);
$t->assertContains('@alice', $renderedHtml, 'renderPostHtml includes @username');
$t->assertContains('&lt;script&gt;alert(1)&lt;/script&gt;', $renderedHtml, 'renderPostHtml HTML-escapes script tags');
$t->assertNotContains('<script>alert(1)</script>', $renderedHtml, 'renderPostHtml does not output raw script tags');
$t->assertContains('Nice post!', $renderedHtml, 'renderPostHtml renders preloaded comments');
$t->assertContains('Yes', $renderedHtml, 'renderPostHtml renders preloaded poll options');
$renderDb->close();

// 4e. SuperAdmin gate (includes/superadmin_gate.php) in isolated temp files
require_once PQ_TEST_ROOT . '/includes/superadmin_gate.php';
$t->assertSame(
    'jika di pohon ada monyet, lalu monyet itu pergi, siapa manusia yang menggantikan monyet itu?',
    SUPERADMIN_GATE_CLUE,
    'SUPERADMIN_GATE_CLUE matches exact riddle text'
);

$gateTempSecrets = $sandbox . '/_test_superadmin_gate_secrets.php';
file_put_contents($gateTempSecrets, "<?php\nreturn [];\n");
@chmod($gateTempSecrets, 0600);

$t->assertSame(
    false,
    hasSuperAdminGateConfigured('boss1', $gateTempSecrets),
    'superadmin gate fails closed when unconfigured (hasSuperAdminGateConfigured === false)'
);
$t->assertSame(
    false,
    verifySuperAdminGateAnswer('boss1', 'anything', $gateTempSecrets),
    'superadmin gate fails closed on verifySuperAdminGateAnswer when unconfigured'
);

$boss1Hash = password_hash('penebang pohon pertama', PASSWORD_DEFAULT);
saveSuperAdminGateHash('boss1', $boss1Hash, $gateTempSecrets);
$t->assertTrue(hasSuperAdminGateConfigured('boss1', $gateTempSecrets), 'boss1 gate is now configured');
$t->assertSame(false, verifySuperAdminGateAnswer('boss1', 'jawaban salah', $gateTempSecrets), 'verifySuperAdminGateAnswer rejects wrong answer');
$t->assertTrue(verifySuperAdminGateAnswer('boss1', '  penebang   pohon PERTAMA ', $gateTempSecrets), 'verifySuperAdminGateAnswer accepts normalized whitespace/case answer');

$boss2Hash = password_hash('tukang kebun kedua', PASSWORD_DEFAULT);
saveSuperAdminGateHash('boss2', $boss2Hash, $gateTempSecrets);
$t->assertTrue(verifySuperAdminGateAnswer('boss2', 'tukang kebun kedua', $gateTempSecrets), 'boss2 gate verifies its own distinct answer');
$t->assertSame(false, verifySuperAdminGateAnswer('boss2', 'penebang pohon pertama', $gateTempSecrets), 'boss2 gate rejects boss1 answer');
$secretsPerms = fileperms($gateTempSecrets) & 0777;
$t->assertSame(0600, $secretsPerms, 'superadmin gate secrets file maintains 0600 permissions');

// 6-digit PIN validation and verification tests
$t->assertTrue(isValidSuperAdminPin('123456'), 'isValidSuperAdminPin accepts 6-digit numeric PIN');
$t->assertTrue(isValidSuperAdminPin('000000'), 'isValidSuperAdminPin accepts leading zeroes');
$t->assertSame(false, isValidSuperAdminPin('12345'), 'isValidSuperAdminPin rejects 5 digits');
$t->assertSame(false, isValidSuperAdminPin('1234567'), 'isValidSuperAdminPin rejects 7 digits');
$t->assertSame(false, isValidSuperAdminPin('12345a'), 'isValidSuperAdminPin rejects non-digits');
$t->assertSame(false, isValidSuperAdminPin(''), 'isValidSuperAdminPin rejects empty string');

saveSuperAdminGatePin('boss3', '654321', $gateTempSecrets);
$t->assertTrue(hasSuperAdminGateConfigured('boss3', $gateTempSecrets), 'boss3 gate is configured with PIN');
$t->assertTrue(verifySuperAdminGatePin('boss3', '654321', $gateTempSecrets), 'verifySuperAdminGatePin accepts valid 6-digit PIN');
$t->assertSame(false, verifySuperAdminGatePin('boss3', '123456', $gateTempSecrets), 'verifySuperAdminGatePin rejects wrong PIN');
$t->assertSame(false, verifySuperAdminGatePin('boss3', '65432', $gateTempSecrets), 'verifySuperAdminGatePin rejects non-6-digit input');
$t->assertTrue(verifySuperAdminGateAnswer('boss3', '654321', $gateTempSecrets), 'verifySuperAdminGateAnswer accepts 6-digit PIN');

// hCaptcha & SMTP resilience tests
$t->assertSame(false, verifyHCaptcha(''), 'verifyHCaptcha rejects empty token');
$t->assertSame(false, verifyHCaptcha('   '), 'verifyHCaptcha rejects whitespace-only token');
$t->assertTrue(verifyHCaptcha('test-token'), 'verifyHCaptcha accepts valid test token in test mode');
$t->assertContains('HCAPTCHA_SITE_KEY', $configCode, 'includes/config.php defines HCAPTCHA_SITE_KEY');
$t->assertContains('c8281cea-6f2c-42c0-886a-2950cb44789a', $configCode, 'includes/config.php has hCaptcha site key default');
$t->assertContains('function isSmtpConfigured', $configCode, 'includes/config.php defines isSmtpConfigured');

$footerCheck = (string)file_get_contents(PQ_TEST_ROOT . '/includes/footer.php');
$t->assertContains('data-sitekey=', $footerCheck, 'footer.php includes hCaptcha widget on registration form');
$t->assertContains('https://js.hcaptcha.com/1/api.js', $footerCheck, 'footer.php includes hCaptcha api.js script');

// Verify support/index.php has no hardcoded webhook token or raw innerHTML concatenation
$supportPageCode = (string)file_get_contents(PQ_TEST_ROOT . '/support/index.php');
$t->assertNotContains('sbwhook-', $supportPageCode, 'support/index.php has no hardcoded sbwhook- token');
$t->assertNotContains('webhookToken', $supportPageCode, 'support/index.php does not expose webhookToken in JS');
$t->assertContains('api/support_submit.php', $supportPageCode, 'support/index.php posts to api/support_submit.php');
$t->assertContains('textContent', $supportPageCode, 'support/index.php uses textContent for safe DOM rendering');

// 4f. Prototype initial QL Level & QLE helper consistency + admin gating
require_once PQ_TEST_ROOT . '/includes/ql_helper.php';
$t->assertSame(0, getTotalQleForLevel(1), 'getTotalQleForLevel(1) returns 0');
foreach ([2, 10, 50, 105] as $targetLvl) {
    $minTotalQle = getTotalQleForLevel($targetLvl);
    $prog = calculateQlProgress($minTotalQle);
    $t->assertSame($targetLvl, $prog['level'], "calculateQlProgress(getTotalQleForLevel($targetLvl)) resolves back to level $targetLvl");
    $t->assertSame(0, $prog['current_qle'], "getTotalQleForLevel($targetLvl) lands cleanly at 0 progress inside level $targetLvl");
}
$adminPageCode = (string)file_get_contents(PQ_TEST_ROOT . '/admin/index.php');
$t->assertContains('proto_ql_level', $adminPageCode, 'admin/index.php supports proto_ql_level for prototype users');
$t->assertContains('proto_qle', $adminPageCode, 'admin/index.php supports proto_qle for prototype users');
$t->assertContains('getTotalQleForLevel', $adminPageCode, 'admin/index.php reconciles initial QL level with cumulative QLE');

// 4g. 7 Tiered Features (Free - Super) Unit & DB Integration Tests
$t7Db = new SQLite3(':memory:');
$t7Db->exec('
    CREATE TABLE users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username TEXT,
        role TEXT DEFAULT "user",
        is_premium INTEGER DEFAULT 0,
        membership_tier TEXT DEFAULT "",
        membership_expires_at TEXT DEFAULT "",
        profile_accent TEXT DEFAULT "",
        mood_text TEXT DEFAULT "",
        hidden_badges TEXT DEFAULT "",
        dm_privacy TEXT DEFAULT "everyone",
        hide_read_receipt INTEGER DEFAULT 0,
        muted_words TEXT DEFAULT ""
    );
    CREATE TABLE posts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER,
        content TEXT,
        image_url TEXT DEFAULT "",
        images_json TEXT DEFAULT "",
        link_url TEXT DEFAULT "",
        link_title TEXT DEFAULT "",
        link_description TEXT DEFAULT "",
        link_image TEXT DEFAULT "",
        edited_at TEXT DEFAULT "",
        status TEXT DEFAULT "published",
        scheduled_at TEXT DEFAULT "",
        views_count INTEGER DEFAULT 0,
        link_clicks INTEGER DEFAULT 0,
        public_code TEXT DEFAULT "",
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    );
    CREATE TABLE pinned_posts (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, post_id INTEGER, pin_order INTEGER DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP);
    CREATE TABLE bookmark_folders (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, name TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, UNIQUE(user_id, name));
    CREATE TABLE bookmarks (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, post_id INTEGER, folder_id INTEGER DEFAULT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP);
    CREATE TABLE follows (id INTEGER PRIMARY KEY AUTOINCREMENT, follower_id INTEGER, following_id INTEGER);
    CREATE TABLE post_analytics_daily (id INTEGER PRIMARY KEY AUTOINCREMENT, post_id INTEGER, user_id INTEGER, date_key TEXT, views INTEGER DEFAULT 0, link_clicks INTEGER DEFAULT 0, UNIQUE(post_id, date_key));
    CREATE TABLE profile_visits_daily (id INTEGER PRIMARY KEY AUTOINCREMENT, profile_user_id INTEGER, date_key TEXT, visits INTEGER DEFAULT 0, UNIQUE(profile_user_id, date_key));
');
$t7Db->exec("INSERT INTO users (id, username, role, membership_tier) VALUES (1, 'free_u', 'user', '')");
$t7Db->exec("INSERT INTO users (id, username, role, is_premium, membership_tier, dm_privacy) VALUES (2, 'basic_u', 'user', 1, 'basic', 'everyone')");
$t7Db->exec("INSERT INTO users (id, username, role, is_premium, membership_tier, dm_privacy) VALUES (3, 'med_u', 'user', 1, 'medium', 'mutual')");
$t7Db->exec("INSERT INTO users (id, username, role, is_premium, membership_tier, hide_read_receipt) VALUES (4, 'super_u', 'user', 1, 'super', 1)");

$pFree = getUserTierPerks($t7Db, 1);
$pBasic = getUserTierPerks($t7Db, 2);
$pMedium = getUserTierPerks($t7Db, 3);
$pSuper = getUserTierPerks($t7Db, 4);

$t->assertSame(true, $pFree['allow_banner'] ?? false, 'Banner is FREE for free tier');
$t->assertSame(true, $pFree['allow_banner_gif'] ?? false, 'Banner GIF is FREE for free tier');
$t->assertSame(1, $pFree['pin_post_limit'] ?? -1, 'Free tier pin_post_limit is 1');
$t->assertSame(3, $pBasic['pin_post_limit'] ?? -1, 'Basic tier pin_post_limit is 3');
$t->assertSame(5, $pMedium['pin_post_limit'] ?? -1, 'Medium tier pin_post_limit is 5');
$t->assertSame(10, $pSuper['pin_post_limit'] ?? -1, 'Super tier pin_post_limit is 10');
$t->assertSame(500, $pFree['post_char_limit'] ?? -1, 'Free tier post_char_limit is 500');
$t->assertSame(5000, $pSuper['post_char_limit'] ?? -1, 'Super tier post_char_limit is 5000');
$t->assertSame(0, $pFree['edit_window_minutes'] ?? -1, 'Free tier edit_window_minutes is 0');
$t->assertSame(10, $pBasic['edit_window_minutes'] ?? -1, 'Basic tier edit_window_minutes is 10');
$t->assertSame(1440, $pMedium['edit_window_minutes'] ?? -1, 'Medium tier edit_window_minutes is 1440');
$t->assertSame(-1, $pSuper['edit_window_minutes'] ?? 0, 'Super tier edit_window_minutes is -1 (unlimited)');
$t->assertSame(8, $pSuper['max_post_images'] ?? -1, 'Super tier max_post_images is 8');
$t->assertSame(10, $pSuper['poll_max_options'] ?? -1, 'Super tier poll_max_options is 10');

// Pin limit enforcement: Free max 1
$t7Db->exec("INSERT INTO posts (id, user_id, content, created_at) VALUES (101, 1, 'Free post 1', '" . gmdate('Y-m-d H:i:s') . "')");
$t7Db->exec("INSERT INTO posts (id, user_id, content, created_at) VALUES (102, 1, 'Free post 2', '" . gmdate('Y-m-d H:i:s') . "')");
$pin1 = togglePinPost($t7Db, 1, 101);
$pin2 = togglePinPost($t7Db, 1, 102);
$t->assertSame(true, $pin1['success'] ?? false, 'Free user can pin 1st post');
$t->assertSame(false, $pin2['success'] ?? true, 'Free user blocked from pinning 2nd post (limit 1)');
$unpin1 = togglePinPost($t7Db, 1, 101);
$t->assertSame(false, $unpin1['pinned'] ?? true, 'Free user can unpin post');

// Edit post window enforcement
$recentTs = gmdate('Y-m-d H:i:s', time() - 120);
$oldTs = gmdate('Y-m-d H:i:s', time() - 3600);
$t7Db->exec("INSERT INTO posts (id, user_id, content, created_at) VALUES (201, 2, 'Basic fresh post', '$recentTs')");
$t7Db->exec("INSERT INTO posts (id, user_id, content, created_at) VALUES (202, 2, 'Basic expired post', '$oldTs')");
$t7Db->exec("INSERT INTO posts (id, user_id, content, link_url, created_at) VALUES (401, 4, 'Super old post', 'https://example.com', '$oldTs')");
$t->assertSame(false, updatePostContent($t7Db, 1, 101, 'Edited free')['success'] ?? true, 'Free user cannot edit posts');
$t->assertSame(true, updatePostContent($t7Db, 2, 201, 'Edited basic fresh')['success'] ?? false, 'Basic user can edit within 10 minutes');
$t->assertSame(false, updatePostContent($t7Db, 2, 202, 'Edited basic old')['success'] ?? true, 'Basic user blocked from editing after 10 minutes');
$superEdit = updatePostContent($t7Db, 4, 401, 'Edited super old');
$t->assertSame(true, $superEdit['success'] ?? false, 'Super user can edit old post anytime');
$t->assertTrue(!empty($superEdit['edited_at']), 'updatePostContent records edited_at timestamp');

// Mute words limit & feed filtering
$tooManyMutes = saveUserMutedWords($t7Db, 1, ['a1', 'a2', 'a3', 'a4', 'a5', 'a6']);
$t->assertSame(false, $tooManyMutes['success'] ?? true, 'Free user blocked from saving >5 mute words');
$okMutes = saveUserMutedWords($t7Db, 1, ['spoiler', 'iklan']);
$t->assertSame(true, $okMutes['success'] ?? false, 'Free user can save <=5 mute words');
$filtered = filterMutedPosts($t7Db, 1, [
    ['id' => 1, 'user_id' => 2, 'content' => 'Ada Spoiler film nih'],
    ['id' => 2, 'user_id' => 2, 'content' => 'Ngopi pagi yuk'],
    ['id' => 3, 'user_id' => 1, 'content' => 'Post sendiri ada spoiler'],
]);
$t->assertSame(2, count($filtered), 'filterMutedPosts hides muted keyword from other users while keeping own posts');

// Bookmark folders tier checks
$t->assertSame(false, createBookmarkFolder($t7Db, 1, 'Resep')['success'] ?? true, 'Free user cannot create bookmark folders');
$fBasic1 = createBookmarkFolder($t7Db, 2, 'Belajar');
$fBasic2 = createBookmarkFolder($t7Db, 2, 'Ide');
$fBasic3 = createBookmarkFolder($t7Db, 2, 'Ketiga');
$t->assertSame(true, $fBasic1['success'] ?? false, 'Basic user can create folder 1');
$t->assertSame(true, $fBasic2['success'] ?? false, 'Basic user can create folder 2');
$t->assertSame(false, $fBasic3['success'] ?? true, 'Basic user blocked from creating 3rd folder (limit 2)');
$t7Db->exec("INSERT INTO bookmarks (user_id, post_id) VALUES (2, 101)");
$basicFolderId = (int)($fBasic1['folders'][0]['id'] ?? 0);
$t->assertSame(true, assignBookmarkToFolder($t7Db, 2, 101, $basicFolderId)['success'] ?? false, 'Basic user can assign bookmark to own folder');

// DM mutual privacy + poll expiry + creator analytics
$dmBlocked = canUserReceiveDmFrom($t7Db, 3, 2);
$t->assertSame(false, $dmBlocked['allowed'] ?? true, 'Medium user with dm_privacy=mutual blocks DM from non-mutual user');
$t7Db->exec("INSERT INTO follows (follower_id, following_id) VALUES (2, 3), (3, 2)");
$dmAllowed = canUserReceiveDmFrom($t7Db, 3, 2);
$t->assertSame(true, $dmAllowed['allowed'] ?? false, 'Medium user with dm_privacy=mutual allows DM after mutual follow');

$t->assertSame(true, isPollExpired(gmdate('Y-m-d H:i:s', time() - 60)), 'isPollExpired detects expired poll');
$t->assertSame(false, isPollExpired(gmdate('Y-m-d H:i:s', time() + 3600)), 'isPollExpired returns false for active poll');

recordPostImpressions($t7Db, [['id' => 401, 'user_id' => 4]], 2);
recordProfileVisit($t7Db, 4, 2);
$dtToday = gmdate('Y-m-d');
$t7Db->exec("UPDATE posts SET link_clicks = 1 WHERE id = 401");
$t7Db->exec("UPDATE post_analytics_daily SET link_clicks = 1 WHERE post_id = 401 AND date_key = '$dtToday'");
$superAnalytics = getCreatorAnalytics($t7Db, 4);
$t->assertSame(30, $superAnalytics['days'] ?? 0, 'Super analytics covers 30 days');
$t->assertTrue(($superAnalytics['total_views'] ?? 0) >= 1, 'recordPostImpressions increments Super creator views');
$t->assertTrue(($superAnalytics['profile_visits'] ?? 0) >= 1, 'recordProfileVisit increments Super profile visits');
$t->assertTrue(($superAnalytics['ctr_pct'] ?? 0) > 0, 'Super analytics computes link CTR percent');

$profileCode = (string)file_get_contents(PQ_TEST_ROOT . '/profile/index.php');
$t->assertContains('name="save_profile"', $profileCode, 'profile/index.php uses unified save_profile button for profile & banner');
$t->assertNotContains('Gratis Semua', $profileCode, 'profile/index.php banner label avoids redundant free wording and uses GIF OK badge');

$memberCode = (string)file_get_contents(PQ_TEST_ROOT . '/member/index.php');
$t->assertContains('<svg', $memberCode, 'member/index.php renders custom SVG icon for Free tier card');
$t->assertContains('<h5 class="fw-bold">Free</h5>', $memberCode, 'member/index.php renders dedicated Free tier card alongside paid tiers');
$t->assertNotContains('<table', $memberCode, 'member/index.php renders Free tier as card instead of table');
$t->assertNotContains('WebP', $memberCode, 'member/index.php omits WebP word in tier benefit labels');
$t->assertContains('250 anggota', $memberCode, 'member/index.php lists Free tier faction member capacity');
$t->assertContains('1.000 anggota', $memberCode, 'member/index.php lists Basic tier faction member capacity');
$t->assertContains('10.000 anggota', $memberCode, 'member/index.php lists Medium tier faction member capacity');
$t->assertContains('25.000 anggota', $memberCode, 'member/index.php lists Super tier faction member capacity');
$t->assertNotContains('bi-crown', $memberCode, 'member/index.php replaces missing bi-crown icon on Super tier with custom SVG');

$coreJsCode = (string)file_get_contents(PQ_TEST_ROOT . '/assets/js/postquily-core.js');
$t->assertNotContains("closest('#deleteConfirmModal') === null", $coreJsCode, 'postquily-core.js does not wipe pendingDeleteId on trash icon click bubble');
$t->assertContains('hidden.bs.modal', $coreJsCode, 'postquily-core.js resets pendingDeleteId when delete modal closes');
$footerCheckCode = (string)file_get_contents(PQ_TEST_ROOT . '/includes/footer.php');
$t->assertContains('id="deleteConfirmNo" data-bs-dismiss="modal"', $footerCheckCode, 'deleteConfirmNo button has data-bs-dismiss="modal"');
$cssCheckCode = (string)file_get_contents(PQ_TEST_ROOT . '/assets/css/postquily.css');
$t->assertNotContains('deletePulse', $cssCheckCode, 'postquily.css removes deletePulse radial-gradient animation from delete icon');
$postPageCode = (string)file_get_contents(PQ_TEST_ROOT . '/post/index.php');
$t->assertNotContains('javascript:', $postPageCode, 'post/index.php avoids CSP-blocked javascript: URI on Back button');
$t->assertContains('postBackBtn', $postPageCode, 'post/index.php uses CSP-nonce Back handler with fallback href');

// 4i. X-style random 8-char base62 post URL tests
$randCode1 = generateRandomPostCode(8);
$randCode2 = generateRandomPostCode(8);
$t->assertTrue(preg_match('/^[0-9A-Za-z]{8}$/', $randCode1) === 1, 'generateRandomPostCode(8) produces 8-char base62 string');
$t->assertTrue($randCode1 !== $randCode2, 'generateRandomPostCode produces non-sequential random codes');

$persistedCode = ensurePostPublicCode($t7Db, 401);
$t->assertTrue(preg_match('/^[0-9A-Za-z]{8}$/', $persistedCode) === 1, 'ensurePostPublicCode persists 8-char base62 code on post');
$t->assertSame($persistedCode, ensurePostPublicCode($t7Db, 401), 'ensurePostPublicCode returns existing code on subsequent calls');
$t->assertSame('../super_u/status/' . $persistedCode, buildPostPath(['id' => 401, 'username' => 'super_u', 'public_code' => $persistedCode], $t7Db, '../'), 'buildPostPath formats X-style /{username}/status/{code} URL');
$t->assertSame('../super_u/status/' . $persistedCode, buildPostUrlById($t7Db, 401, '../'), 'buildPostUrlById resolves X-style /{username}/status/{code} URL from DB');

$htaccessCode = (string)file_get_contents(PQ_TEST_ROOT . '/.htaccess');
$routerCode = (string)file_get_contents(PQ_TEST_ROOT . '/router.php');
$t->assertContains('status/([A-Za-z0-9]{8})', $htaccessCode, '.htaccess configures X-style /{username}/status/{8char} rewrite');
$t->assertContains('status/([A-Za-z0-9]{8})', $routerCode, 'router.php mirrors X-style /{username}/status/{8char} route');

// 4j. Upload security hardening (.htaccess) & Chat/DM animation optimizations
$t->assertTrue(is_file(PQ_TEST_ROOT . '/uploads/.htaccess'), 'uploads/.htaccess exists to block PHP execution');
$t->assertContains('php_flag engine off', (string)file_get_contents(PQ_TEST_ROOT . '/uploads/.htaccess'), 'uploads/.htaccess disables PHP engine');
$t->assertTrue(is_file(PQ_TEST_ROOT . '/stickers/.htaccess'), 'stickers/.htaccess exists to block PHP execution');

$cssAnimCode = (string)file_get_contents(PQ_TEST_ROOT . '/assets/css/postquily.css');
$jsCoreCode = (string)file_get_contents(PQ_TEST_ROOT . '/assets/js/postquily-core.js');
$chatCode = (string)file_get_contents(PQ_TEST_ROOT . '/chat/index.php');
$dmCode = (string)file_get_contents(PQ_TEST_ROOT . '/dm/index.php');
$t->assertContains('pqValidateImageFile', $jsCoreCode, 'postquily-core.js validates image magic bytes & double extensions client-side');
$t->assertContains('grid-template-rows:0fr', $cssAnimCode, 'bottom-nav-drawer uses smooth CSS grid-template-rows transition');
$t->assertNotContains('backdrop-filter:blur(25px)', $cssAnimCode, 'bottom-nav removes heavy backdrop-filter:blur(25px) frame drop');
$t->assertNotContains('filter: blur(', $chatCode, 'chat/index.php avoids frame-dropping CSS filter blur animation');
$t->assertContains('#emojiPanel.is-open', $dmCode, 'dm/index.php uses GPU-composited #emojiPanel.is-open transition');

// 4k. Moderator & Super post deletion permissions & quotas (ModerationService parity)
$t->assertSame(true, canDisplayModDeleteButton(10, 'moderator', 20, 'user'), 'Moderator sees delete button on regular user posts');
$t->assertSame(true, canDisplayModDeleteButton(10, 'moderator', 20, 'basic'), 'Moderator sees delete button on basic user posts');
$t->assertSame(false, canDisplayModDeleteButton(10, 'moderator', 21, 'super'), 'Moderator does not see delete button on super user posts');
$t->assertSame(false, canDisplayModDeleteButton(10, 'moderator', 22, 'admin'), 'Moderator does not see delete button on admin posts');
$t->assertSame(false, canDisplayModDeleteButton(10, 'moderator', 23, 'moderator'), 'Moderator does not see delete button on fellow moderator posts');

$modDb = new SQLite3(':memory:');
$modDb->exec('
    CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, role TEXT DEFAULT "user", is_active INTEGER DEFAULT 1);
    CREATE TABLE moderation_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, actor_id INTEGER NOT NULL, actor_role TEXT DEFAULT "", target_type TEXT NOT NULL, target_id INTEGER NOT NULL, target_owner_id INTEGER NOT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP);
');
$modDb->exec("INSERT INTO users (id, role, is_active) VALUES (1, 'moderator', 1), (2, 'super', 1), (3, 'user', 1), (4, 'admin', 1)");

for ($mi = 1; $mi <= 3; $mi++) {
    $modPerm = checkAndConsumeModerationPermission($modDb, 1, 3, 'user', 'post', 500 + $mi, 3, 150);
    $t->assertSame(true, $modPerm['allowed'], "Moderator delete #{$mi} allowed within 3/day cap");
}
$modLimit = checkAndConsumeModerationPermission($modDb, 1, 3, 'user', 'post', 504, 3, 150);
$t->assertSame(false, $modLimit['allowed'], 'Moderator 4th delete hits 3/day limit');
$t->assertSame(429, $modLimit['http'], 'Moderator limit returns HTTP 429');

$modSuperTarget = checkAndConsumeModerationPermission($modDb, 1, 2, 'super', 'post', 510, 3, 150);
$t->assertSame(false, $modSuperTarget['allowed'], 'Moderator blocked from deleting super user post');
$t->assertSame(403, $modSuperTarget['http'], 'Moderator deleting super post returns 403');
$modAdminTarget = checkAndConsumeModerationPermission($modDb, 1, 4, 'admin', 'post', 511, 3, 150);
$t->assertSame(false, $modAdminTarget['allowed'], 'Moderator blocked from deleting admin post');
$t->assertSame(403, $modAdminTarget['http'], 'Moderator deleting admin post returns 403');

for ($si = 1; $si <= 3; $si++) {
    $spOk = checkAndConsumeModerationPermission($modDb, 2, 3, 'user', 'post', 600 + $si, 3, 150);
    $t->assertSame(true, $spOk['allowed'], "Super tier helper delete #{$si} allowed within 3/day cap");
}
$spLimit = checkAndConsumeModerationPermission($modDb, 2, 3, 'user', 'post', 604, 3, 150);
$t->assertSame(false, $spLimit['allowed'], 'Super tier 4th delete hits 3/day limit');
$t->assertSame(429, $spLimit['http'], 'Super tier limit returns HTTP 429');

// 4l. Check-in hero QL emblem styling (transparent bg + larger vibrant icon)
$checkinCode = file_get_contents(PQ_TEST_ROOT . '/checkin/index.php');
$t->assertContains('.ql-emblem-hero{display:flex;align-items:center;justify-content:center;flex-shrink:0;background:transparent;border:none;', $checkinCode, 'checkin/index.php removes background box from .ql-emblem-hero');
$t->assertContains('getQlOriginalIconSvg(56, \'coin\')', $checkinCode, 'checkin/index.php enlarges hero QL icon to 56px');

// 4m. Factions system (14 tier perks, custom roles/permissions, topics/reactions, FCP caps & rollback, no gradients)
$factionsIndexCode = (string)file_get_contents(PQ_TEST_ROOT . '/factions/index.php');
$factionsViewCode = (string)file_get_contents(PQ_TEST_ROOT . '/factions/view.php');
$t->assertNotContains('linear-gradient', $factionsIndexCode, 'factions/index.php uses solid colors without linear-gradient');
$t->assertNotContains('radial-gradient', $factionsIndexCode, 'factions/index.php uses solid colors without radial-gradient');
$t->assertNotContains('linear-gradient', $factionsViewCode, 'factions/view.php uses solid colors without linear-gradient');
$t->assertNotContains('radial-gradient', $factionsViewCode, 'factions/view.php uses solid colors without radial-gradient');

$t->assertSame(1, $pFree['faction_create_limit'], 'Free tier faction_create_limit is 1');
$t->assertSame(250, $pFree['faction_max_members'], 'Free tier faction_max_members is 250');
$t->assertSame(3, $pBasic['faction_create_limit'], 'Basic tier faction_create_limit is 3');
$t->assertSame(1000, $pBasic['faction_max_members'], 'Basic tier faction_max_members is 1000');
$t->assertSame(5, $pMedium['faction_create_limit'], 'Medium tier faction_create_limit is 5');
$t->assertSame(10000, $pMedium['faction_max_members'], 'Medium tier faction_max_members is 10000');
$t->assertSame(10, $pSuper['faction_create_limit'], 'Super tier faction_create_limit is 10');
$t->assertSame(25000, $pSuper['faction_max_members'], 'Super tier faction_max_members is 25000');

$fDb = new SQLite3(':memory:');
$fDb->exec('
    CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT, avatar_url TEXT DEFAULT "", role TEXT DEFAULT "user", membership_tier TEXT DEFAULT "", is_premium INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, ql_level INTEGER DEFAULT 1, qle INTEGER DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP);
    CREATE TABLE ql_qle_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, source TEXT, delta_qle INTEGER, note TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP);
    CREATE TABLE notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, from_user_id INTEGER, type TEXT, message TEXT, link TEXT, is_read INTEGER DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP);
');
$fDb->exec("INSERT INTO users (id, username, role, membership_tier, is_premium, ql_level, created_at) VALUES
    (1, 'superlead', 'super', 'super', 1, 1, '2026-11-18 10:00:00'),
    (2, 'freemem', 'user', '', 0, 5, '2026-10-01 10:00:00'),
    (3, 'siteadmin', 'admin', '', 0, 1, '2026-11-18 10:00:00'),
    (4, 'outsider', 'user', '', 0, 1, '2026-11-18 10:00:00'),
    (5, 'free_new', 'user', '', 0, 6, '2026-11-18 10:00:00'),
    (6, 'free_lowql', 'user', '', 0, 4, '2026-10-01 10:00:00'),
    (7, 'basic_new', 'basic', 'basic', 1, 1, '2026-11-18 10:00:00')");
ensureFactionSchema($fDb);

$t->assertSame(false, getUserFactionCreateEligibility($fDb, 5, '2026-12-17')['eligible'], 'Free user joined 18 Nov 2026 blocked before 18 Dec 2026');
$t->assertSame('2026-12-18', getUserFactionCreateEligibility($fDb, 5, '2026-12-17')['unlock_date'], 'Free user joined 18 Nov 2026 unlocks on 2026-12-18');
$t->assertSame(true, getUserFactionCreateEligibility($fDb, 5, '2026-12-18')['eligible'], 'Free user with QL 6 unlocks on 18 Dec 2026');
$t->assertSame(false, getUserFactionCreateEligibility($fDb, 6, '2026-12-18')['eligible'], 'Free user old enough but QL Lv 4 (<5) is blocked');
$t->assertSame(true, getUserFactionCreateEligibility($fDb, 7, '2026-11-18')['eligible'], 'Basic user joined today with QL Lv 1 can create faction immediately');

$freeBlocked = createFaction($fDb, 4, ['name' => 'Tuyul Guild', 'short_code' => 'TYL']);
$t->assertSame(false, $freeBlocked['success'], 'New Free user at QL Lv 1 is rejected by createFaction');
$t->assertSame(403, $freeBlocked['http'] ?? 0, 'New Free user rejected createFaction returns 403');

$basicCreated = createFaction($fDb, 7, ['name' => 'Basic Pioneers', 'short_code' => 'BPC']);
$t->assertSame(true, $basicCreated['success'], 'New Basic user at QL Lv 1 can create faction immediately');

$createdF = createFaction($fDb, 1, [
    'name' => 'Garuda Squad',
    'short_code' => 'GRD',
    'accent_color' => '#2563eb',
    'emblem_key' => 'shield',
    'description' => 'Testing faction',
]);
$t->assertSame(true, $createdF['success'], 'Super user can create custom faction');
$newFid = (int)$createdF['faction_id'];
$newFactionRow = getFactionById($fDb, $newFid);
$t->assertSame(25000, (int)$newFactionRow['max_members'], 'Super-owned faction gets 25000 max_members');

$joinedMem = joinFaction($fDb, $newFid, 2, true);
$t->assertSame(true, $joinedMem['success'], 'Free user can join faction');

$customRoleRes = saveFactionCustomRole($fDb, $newFid, 3, [
    'name' => 'Strategist',
    'badge_color' => '#dc2626',
    'priority' => 60,
    'permissions' => ['post_announcement' => true, 'pin_message' => true, 'manage_quests' => true],
]);
$t->assertSame(true, $customRoleRes['success'], 'Site admin can create custom faction role with granular permissions');
$assignRes = assignFactionMemberRole($fDb, $newFid, 1, 2, (int)$customRoleRes['role_id']);
$t->assertSame(true, $assignRes['success'], 'Faction leader can assign custom role to member');
$t->assertSame(true, factionUserHasPermission($fDb, $newFid, 2, 'post_announcement'), 'Assigned custom role grants post_announcement permission');
$t->assertSame(false, factionUserHasPermission($fDb, $newFid, 2, 'kick_member'), 'Assigned custom role denies ungranted kick_member permission');

$topicsList = getFactionTopics($fDb, $newFid);
$annTopicId = (int)$topicsList[0]['id'];
$msgRes = postFactionMessage($fDb, null, $newFid, $annTopicId, 2, ['message' => 'Pengumuman perdana faksi!']);
$t->assertSame(true, $msgRes['success'], 'Custom role with post_announcement can post in read-only announcement topic');
$reactRes = toggleFactionMessageReaction($fDb, $newFid, (int)$msgRes['message_id'], 1, '🔥');
$t->assertSame(true, $reactRes['active'], 'Member can add emoji reaction to faction message');
$outMsgRes = postFactionMessage($fDb, null, $newFid, (int)$topicsList[1]['id'], 4, ['message' => 'Halo luar']);
$t->assertSame(false, $outMsgRes['success'], 'Non-member is blocked from posting in faction chat');
$t->assertSame(403, $outMsgRes['http'] ?? 0, 'Non-member chat post returns 403');
$outReactRes = toggleFactionMessageReaction($fDb, $newFid, (int)$msgRes['message_id'], 4, '👍');
$t->assertSame(false, $outReactRes['success'], 'Non-member is blocked from reacting to faction chat message');
$t->assertSame(403, $outReactRes['http'] ?? 0, 'Non-member chat reaction returns 403');
$admMsgRes = postFactionMessage($fDb, null, $newFid, (int)$topicsList[1]['id'], 3, ['message' => 'Halo dari admin']);
$t->assertSame(true, $admMsgRes['success'], 'Site admin can post in faction chat without joining');
$admReactRes = toggleFactionMessageReaction($fDb, $newFid, (int)$admMsgRes['message_id'], 3, '🔥');
$t->assertSame(true, $admReactRes['active'], 'Site admin can react to faction chat without joining');

$fcp1 = awardFactionFcp($fDb, 2, 'checkin', 20, 'ci_1');
$t->assertSame(20, $fcp1['awarded'], 'Primary faction member earns 20 FCP for check-in');
$fcpCap = awardFactionFcp($fDb, 2, 'checkin', 20, 'ci_2');
$t->assertSame(0, $fcpCap['awarded'], 'Check-in FCP daily bucket cap (20) enforced');

rollbackUserFactionFcp($fDb, 2);
$rolledStat = $fDb->querySingle("SELECT total_fcp FROM faction_period_stats WHERE faction_id = $newFid");
$t->assertSame(0, (int)$rolledStat, 'rollbackUserFactionFcp clears voided user FCP from faction period stats');

$pollState1 = getFactionTopicPollState($fDb, $newFid, $annTopicId);
$t->assertSame((int)$msgRes['message_id'], (int)$pollState1['max_id'], 'getFactionTopicPollState tracks latest non-deleted message ID');
toggleFactionMessageReaction($fDb, $newFid, (int)$msgRes['message_id'], 1, '⚡');
$pollState2 = getFactionTopicPollState($fDb, $newFid, $annTopicId);
$t->assertTrue($pollState1['sig'] !== $pollState2['sig'], 'getFactionTopicPollState updates signature when reactions change');

awardFactionFcp($fDb, 2, 'post', 20, 'settle_p1');
awardFactionFcp($fDb, 7, 'post', 10, 'settle_p2');
$currWeekPk = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('o-\WW');
$unclosedReject = settleFactionPeriod($fDb, $currWeekPk, false);
$t->assertSame(false, $unclosedReject['success'], 'settleFactionPeriod refuses to close active week unless allowCurrentPeriod=true');

$qleBeforeFree = (int)$fDb->querySingle('SELECT COALESCE(qle, 0) FROM users WHERE id = 2');
$qleBeforeBasic = (int)$fDb->querySingle('SELECT COALESCE(qle, 0) FROM users WHERE id = 7');
$settled = settleFactionPeriod($fDb, $currWeekPk, true);
$t->assertSame(true, $settled['success'], 'settleFactionPeriod closes weekly period cleanly');
$t->assertTrue((int)($settled['trophies_awarded'] ?? 0) >= 2, 'settleFactionPeriod awards trophies to ranked factions');

$trophiesGrd = getFactionTrophies($fDb, $newFid);
$t->assertSame(1, count($trophiesGrd), 'Winning faction receives weekly trophy record');
$t->assertSame(1, (int)$trophiesGrd[0]['rank_pos'], 'Top-scoring faction receives rank #1 trophy');

$qleAfterFree = (int)$fDb->querySingle('SELECT COALESCE(qle, 0) FROM users WHERE id = 2');
$qleAfterBasic = (int)$fDb->querySingle('SELECT COALESCE(qle, 0) FROM users WHERE id = 7');
$t->assertSame(120, $qleAfterFree - $qleBeforeFree, 'Rank #1 active primary Free member receives 120 QLE weekly prize');
$t->assertTrue(($qleAfterBasic - $qleBeforeBasic) > 80, 'Rank #2 active primary Basic member receives >80 QLE with tier bonus');

$settledAgain = settleFactionPeriod($fDb, $currWeekPk, true);
$t->assertSame(true, $settledAgain['already_settled'] ?? false, 'Repeated settleFactionPeriod call is idempotent');
$t->assertSame($qleAfterFree, (int)$fDb->querySingle('SELECT COALESCE(qle, 0) FROM users WHERE id = 2'), 'Idempotent re-settle does not double-credit QLE');
$t->assertTrue(file_exists(PQ_TEST_ROOT . '/scripts/faction_weekly_settlement.php'), 'CLI weekly settlement script exists');

// Global & 2026+ Yearly Leaderboard unit checks
ensureLeaderboardSchema($fDb);
$todayWib = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
$fDb->exec("UPDATE users SET checkin_streak = 50, last_checkin_date = '2026-01-01' WHERE id = 4");
$fDb->exec("UPDATE users SET checkin_streak = 12, last_checkin_date = '" . SQLite3::escapeString($todayWib) . "' WHERE id = 2");
$streakBoard = getGlobalUserLeaderboard($fDb, 'streak', 10);
$t->assertSame(2, (int)$streakBoard[0]['id'], 'Streak leaderboard ranks active streak above expired stale streak');
$qlBoard = getGlobalUserLeaderboard($fDb, 'ql', 10);
$t->assertSame(5, (int)$qlBoard[0]['id'], 'QL leaderboard ranks highest QL level user first');
$qleBoard = getGlobalUserLeaderboard($fDb, 'qle', 10);
$t->assertSame(2, (int)$qleBoard[0]['id'], 'QLE leaderboard ranks highest QLE user first');

$fDb->exec("INSERT INTO faction_point_logs (faction_id, user_id, period_key, date_key, source, delta_fcp, note, is_void) VALUES ($newFid, 2, '2025-W52', '2025-12-30', 'post', 999, 'Pre-2026 entry', 0)");
$yearsAvail = getLeaderboardAvailableFcpYears($fDb);
$t->assertSame(false, in_array(2025, $yearsAvail, true), 'Yearly FCP years list starts strictly at 2026+ and excludes 2025');
$logs2026 = getYearlyFcpLogs($fDb, 2026, 20);
$t->assertTrue(count($logs2026) >= 1, 'getYearlyFcpLogs returns 2026+ FCP log entries');
$logsClamped = getYearlyFcpLogs($fDb, 2025, 20);
$hasPre2026Log = false;
foreach ($logsClamped as $lgRow) {
    if (str_starts_with((string)$lgRow['date_key'], '2025')) {
        $hasPre2026Log = true;
    }
}
$t->assertSame(false, $hasPre2026Log, 'getYearlyFcpLogs never exposes pre-2026 FCP log rows even if year=2025 requested');
$yearlyBoard2026 = getYearlyFcpLeaderboard($fDb, 2026, 10);
$t->assertSame($newFid, (int)$yearlyBoard2026[0]['id'], 'Yearly FCP leaderboard aggregates 2026 FCP without counting 2025 logs');
$t->assertSame(20, (int)$yearlyBoard2026[0]['yearly_fcp'], 'Yearly FCP 2026 excludes 999 FCP from 2025');

// ---------------------------------------------------------------------------
// 5. Verify production SQLite databases were untouched
// ---------------------------------------------------------------------------
$afterDataDb = snapshotFile($prodDataDb);
$afterStikerDb = snapshotFile($prodStikerDb);
$t->assertSame($beforeDataDb, $afterDataDb, 'Production data.db was not modified');
$t->assertSame($beforeStikerDb, $afterStikerDb, 'Production stiker.db was not modified');

echo "\nSummary: {$t->passed} passed, {$t->failed} failed\n";
if ($t->failed > 0) {
    exit(1);
}
exit(0);
