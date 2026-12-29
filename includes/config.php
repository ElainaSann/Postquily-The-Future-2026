<?php
$cookieParams = [
    'httponly' => true,
    'samesite' => 'Lax',
];
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    $cookieParams['secure'] = true;
}
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params($cookieParams);
    session_start();
}
error_reporting(E_ALL);
ini_set('display_errors', 0);

define('ROOT', dirname(__DIR__));
define('POSTS_PER_PAGE', 10);
define('UPLOAD_DIR', ROOT . '/uploads/');
define('STORAGE_DIR', ROOT . '/storage');
define('MAX_UPLOAD_SIZE', 10 * 1024 * 1024);
define('ALLOWED_IMAGE_TYPES', ['image/jpeg', 'image/png', 'image/gif', 'image/webp']);

/**
 * Parse a .env file and populate environment variables without overwriting existing ones.
 */
function loadEnvFile(string $path): void {
    if (!is_file($path) || !is_readable($path)) {
        return;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }
    foreach ($lines as $rawLine) {
        $line = trim($rawLine);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (str_starts_with($line, 'export ')) {
            $line = ltrim(substr($line, 7));
        }
        $eqPos = strpos($line, '=');
        if ($eqPos === false) {
            continue;
        }
        $name = trim(substr($line, 0, $eqPos));
        $value = trim(substr($line, $eqPos + 1));
        if ($name === '') {
            continue;
        }

        $len = strlen($value);
        if ($len >= 2 && (
            ($value[0] === '"' && $value[$len - 1] === '"')
            || ($value[0] === "'" && $value[$len - 1] === "'")
        )) {
            $quote = $value[0];
            $value = substr($value, 1, -1);
            if ($quote === '"') {
                $value = strtr($value, [
                    '\\"' => '"',
                    '\\\\' => '\\',
                    '\\n' => "\n",
                    '\\r' => "\r",
                ]);
            }
        } else {
            $value = preg_replace('/\s+#.*$/', '', $value) ?? $value;
        }

        if (getenv($name) === false && !array_key_exists($name, $_ENV) && !array_key_exists($name, $_SERVER)) {
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
            putenv($name . '=' . $value);
        }
    }
}

/**
 * Retrieve a configuration value from environment variables with an optional default.
 */
function envValue(string $key, string $default = ''): string {
    if (array_key_exists($key, $_ENV) && $_ENV[$key] !== null && $_ENV[$key] !== '') {
        return (string)$_ENV[$key];
    }
    if (array_key_exists($key, $_SERVER) && $_SERVER[$key] !== null && $_SERVER[$key] !== '') {
        return (string)$_SERVER[$key];
    }
    $val = getenv($key);
    if ($val !== false && $val !== '') {
        return (string)$val;
    }
    return $default;
}

loadEnvFile(ROOT . '/.env');

define('APP_ENV', envValue('APP_ENV', 'production'));

define('GOOGLE_CLIENT_ID', envValue('GOOGLE_CLIENT_ID'));
define('GOOGLE_CLIENT_SECRET', envValue('GOOGLE_CLIENT_SECRET'));
define('GOOGLE_REDIRECT_URI', envValue('GOOGLE_REDIRECT_URI'));

define('GITHUB_CLIENT_ID', envValue('GITHUB_CLIENT_ID'));
define('GITHUB_CLIENT_SECRET', envValue('GITHUB_CLIENT_SECRET'));
define('GITHUB_REDIRECT_URI', envValue('GITHUB_REDIRECT_URI'));

define('MICROSOFT_CLIENT_ID', envValue('MICROSOFT_CLIENT_ID'));
define('MICROSOFT_CLIENT_SECRET', envValue('MICROSOFT_CLIENT_SECRET'));
define('MICROSOFT_TENANT_ID', envValue('MICROSOFT_TENANT_ID'));
define('MICROSOFT_REDIRECT_URI', envValue('MICROSOFT_REDIRECT_URI'));

define('RESEND_API_KEY', envValue('RESEND_API_KEY'));
define('SITE_URL', envValue('SITE_URL'));

// Gmail SMTP Configuration
define('SMTP_HOST', envValue('SMTP_HOST', 'smtp.gmail.com'));
define('SMTP_PORT', (int) envValue('SMTP_PORT', '587'));
define('SMTP_USER', envValue('SMTP_USER'));
define('SMTP_PASS', envValue('SMTP_PASS'));
define('SMTP_FROM_NAME', envValue('SMTP_FROM_NAME', 'Postquily'));

if (!is_dir(UPLOAD_DIR)) {
    mkdir(UPLOAD_DIR, 0755, true);
}
if (!is_dir(STORAGE_DIR)) {
    mkdir(STORAGE_DIR, 0755, true);
}

function cspNonce(): string {
    static $nonce = null;
    if ($nonce === null) {
        $nonce = base64_encode(random_bytes(16));
    }
    return $nonce;
}

function sendSecurityHeaders(): void {
    if (headers_sent()) {
        return;
    }
    $nonce = cspNonce();
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header(
        "Content-Security-Policy: default-src 'self'; base-uri 'self'; object-src 'none'; frame-ancestors 'self'; "
        . "img-src 'self' data: blob: https:; "
        . "font-src 'self' data: https://fonts.gstatic.com https://cdn.jsdelivr.net; "
        . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdn.jsdelivr.net; "
        . "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; "
        . "script-src-elem 'self' 'nonce-" . $nonce . "' https://cdn.jsdelivr.net; "
        . "script-src-attr 'unsafe-inline'; "
        . "connect-src 'self' https://cdn.jsdelivr.net"
    );
}

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    sendSecurityHeaders();
}

function logSecurityAudit(string $event, array $context = []): void {
    try {
        if (!is_dir(STORAGE_DIR)) {
            @mkdir(STORAGE_DIR, 0755, true);
        }
        $ip = function_exists('getClientIp')
            ? getClientIp()
            : (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $entry = [
            'ts' => date('c'),
            'event' => $event,
            'user_id' => isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
            'ip' => $ip,
            'ua' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            'context' => $context,
        ];
        $line = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (is_string($line)) {
            @file_put_contents(STORAGE_DIR . '/audit.log', $line . "\n", FILE_APPEND | LOCK_EX);
        }
    } catch (Throwable) {
    }
}

function generateCsrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function getCsrfToken(): string {
    return $_SESSION['csrf_token'] ?? generateCsrfToken();
}

function verifyCsrfToken(string $token): bool {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function csrfField(): string {
    return '<input type="hidden" name="csrf_token" value="' . getCsrfToken() . '">';
}

function getBridgeSharedSecret(): string {
    return envValue('BRIDGE_SHARED_SECRET');
}

function jsonResponse(array $data, int $status = 200): never {
    if (!headers_sent()) {
        header('Content-Type: application/json');
        http_response_code($status);
    }
    echo json_encode($data);
    exit;
}

function requireAuthUser(): int {
    if (empty($_SESSION['user_id']) || (int)$_SESSION['user_id'] <= 0) {
        jsonResponse(['success' => false, 'error' => 'Unauthorized'], 401);
    }
    return (int)$_SESSION['user_id'];
}

function requirePostMethod(): void {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        jsonResponse(['success' => false, 'error' => 'Method Not Allowed'], 405);
    }
}

function requireCsrfRequest(?array $jsonPayload = null): void {
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($jsonPayload['csrf_token'] ?? '');
    if (!is_string($token) || !verifyCsrfToken($token)) {
        jsonResponse(['success' => false, 'error' => 'Invalid CSRF token'], 403);
    }
}

function ensureRateLimitsTable(SQLite3 $db): void {
    static $initialized = null;
    if ($initialized === null) {
        $initialized = new WeakMap();
    }
    if (isset($initialized[$db])) {
        return;
    }
    $exists = $db->querySingle("SELECT 1 FROM sqlite_master WHERE type='table' AND name='rate_limits' LIMIT 1");
    if (empty($exists)) {
        $db->exec('CREATE TABLE IF NOT EXISTS rate_limits (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            bucket TEXT NOT NULL,
            created_at INTEGER NOT NULL
        )');
        $db->exec('CREATE INDEX IF NOT EXISTS idx_rate_limits_bucket_created ON rate_limits (bucket, created_at)');
    }
    $initialized[$db] = true;
}

/**
 * Check whether the bucket is within its allowed request budget.
 *
 * @return bool True if allowed (under limit), false if rate limit exceeded.
 */
function rateLimitCheck(SQLite3 $db, string $bucket, int $maxAttempts, int $windowSeconds): bool {
    if ($maxAttempts <= 0) {
        return false;
    }
    ensureRateLimitsTable($db);
    $cutoff = time() - max(1, $windowSeconds);
    $stmt = $db->prepare('SELECT COUNT(*) FROM rate_limits WHERE bucket = :b AND created_at > :cutoff');
    if (!$stmt) {
        return true;
    }
    $stmt->bindValue(':b', $bucket, SQLITE3_TEXT);
    $stmt->bindValue(':cutoff', $cutoff, SQLITE3_INTEGER);
    $row = $stmt->execute()->fetchArray(SQLITE3_NUM);
    $count = (int)($row[0] ?? 0);
    return $count < $maxAttempts;
}

/**
 * Record an attempt in the rate_limits table and prune expired entries for the bucket.
 */
function rateLimitRecord(SQLite3 $db, string $bucket, int $windowSeconds): void {
    ensureRateLimitsTable($db);
    $now = time();
    $cutoff = $now - max(1, $windowSeconds);

    $del = $db->prepare('DELETE FROM rate_limits WHERE bucket = :b AND created_at <= :cutoff');
    if ($del) {
        $del->bindValue(':b', $bucket, SQLITE3_TEXT);
        $del->bindValue(':cutoff', $cutoff, SQLITE3_INTEGER);
        $del->execute();
    }

    $ins = $db->prepare('INSERT INTO rate_limits (bucket, created_at) VALUES (:b, :now)');
    if ($ins) {
        $ins->bindValue(':b', $bucket, SQLITE3_TEXT);
        $ins->bindValue(':now', $now, SQLITE3_INTEGER);
        $ins->execute();
    }
}

function addColumnIfMissing(SQLite3 $db, string $table, string $col, string $def): void {
    if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table) !== 1 || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $col) !== 1) {
        return;
    }
    $sql = "PRAGMA table_info($table)";
    $res = $db->query($sql);
    while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
        if ($row['name'] === $col) return;
    }
    $sql = "ALTER TABLE $table ADD COLUMN $col $def";
    $db->exec($sql);
}

function needsSchemaInit(SQLite3 $db, string $dbPath, string $stampPath, string $sentinelTable): bool {
    if (!is_file($stampPath) || !is_file($dbPath) || filesize($dbPath) === 0) {
        return true;
    }
    $stmt = $db->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = :t LIMIT 1");
    $stmt->bindValue(':t', $sentinelTable, SQLITE3_TEXT);
    $hasTable = $stmt->execute()->fetchArray(SQLITE3_NUM);
    return empty($hasTable);
}

function generateDefaultAvatarUrl(?string $seed = null): string {
    if ($seed === null || trim($seed) === '') {
        $seed = bin2hex(random_bytes(4));
    } else {
        $seed = trim($seed);
    }
    return 'https://api.dicebear.com/11.x/shadows/svg?seed=' . rawurlencode($seed);
}

function bootstrapSuperAdmins(SQLite3 $db): void {
    $seedAccounts = [
        ['username' => 'silo', 'email' => 'silo@localhost', 'password' => 'silocihuy'],
        ['username' => 'rizal', 'email' => 'rizal@localhost', 'password' => 'rizal'],
    ];

    $rawUsers = trim(envValue('ADMIN_BOOTSTRAP_USERS'));
    $defaultPass = envValue('ADMIN_BOOTSTRAP_PASS');
    if ($rawUsers !== '' || $defaultPass !== '') {
        if ($rawUsers === '') {
            $rawUsers = 'admin:admin@localhost';
        }
        $entries = array_filter(array_map('trim', explode(',', $rawUsers)), static fn (string $v): bool => $v !== '');
        foreach ($entries as $entry) {
            $parts = explode(':', $entry, 3);
            $uname = trim($parts[0] ?? '');
            $email = trim($parts[1] ?? '');
            $pw = $parts[2] ?? $defaultPass;
            if ($uname === '' || $pw === '') {
                continue;
            }
            if ($email === '') {
                $email = $uname . '@localhost';
            }
            $seedAccounts[] = ['username' => $uname, 'email' => $email, 'password' => $pw];
        }
    }

    foreach ($seedAccounts as $acct) {
        $uname = $acct['username'];
        $email = $acct['email'];
        $pw = $acct['password'];

        $stmt = $db->prepare('SELECT id FROM users WHERE LOWER(username) = LOWER(:u) LIMIT 1');
        if (!$stmt) {
            continue;
        }
        $stmt->bindValue(':u', $uname, SQLITE3_TEXT);
        $exists = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
        if (!$exists) {
            $hash = password_hash($pw, PASSWORD_DEFAULT);
            $defaultAvatar = generateDefaultAvatarUrl();
            $ins = $db->prepare("INSERT INTO users (username, email, password, role, avatar_url, is_verified, email_verified, is_active) VALUES (:u, :e, :p, 'superadmin', :a, 1, 1, 1)");
            if ($ins) {
                $ins->bindValue(':u', $uname, SQLITE3_TEXT);
                $ins->bindValue(':e', $email, SQLITE3_TEXT);
                $ins->bindValue(':p', $hash, SQLITE3_TEXT);
                $ins->bindValue(':a', $defaultAvatar, SQLITE3_TEXT);
                $ins->execute();
            }
        }
    }
}

$dbPath = ROOT . '/data.db';
$db = new SQLite3($dbPath);
$db->busyTimeout(3000);
$db->exec('PRAGMA journal_mode=WAL');

$schemaStamp = STORAGE_DIR . '/schema_v4.stamp';
if (needsSchemaInit($db, $dbPath, $schemaStamp, 'users')) {
    // Core tables
    $db->exec('CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username TEXT UNIQUE,
        email TEXT UNIQUE,
        password TEXT,
        role TEXT DEFAULT "user",
        is_verified INTEGER DEFAULT 1,
        is_active INTEGER DEFAULT 1,
        bio TEXT DEFAULT "",
        avatar_url TEXT DEFAULT "",
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS posts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER,
        content TEXT,
        image_url TEXT DEFAULT "",
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS comments (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        post_id INTEGER,
        user_id INTEGER,
        parent_id INTEGER DEFAULT NULL,
        content TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS stories (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER,
        image_url TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS likes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        post_id INTEGER,
        user_id INTEGER,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE(post_id, user_id)
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS follows (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        follower_id INTEGER,
        following_id INTEGER,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE(follower_id, following_id)
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS public_chat (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER,
        message TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS notifications (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER,
        from_user_id INTEGER DEFAULT NULL,
        type TEXT DEFAULT "info",
        message TEXT,
        link TEXT DEFAULT "",
        is_read INTEGER DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS bookmarks (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER,
        post_id INTEGER,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE(user_id, post_id)
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS reposts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER,
        post_id INTEGER,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE(user_id, post_id)
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS polls (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        post_id INTEGER,
        options TEXT,
        bar_color TEXT DEFAULT "#0d6efd",
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS poll_votes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        poll_id INTEGER,
        user_id INTEGER,
        option_index INTEGER,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE(poll_id, user_id)
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS messages (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        sender_id INTEGER,
        receiver_id INTEGER,
        content TEXT,
        is_read INTEGER DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS dm_pings (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        sender_id INTEGER NOT NULL,
        receiver_id INTEGER NOT NULL,
        status TEXT DEFAULT "ringing",
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS settings (
        key TEXT PRIMARY KEY,
        value TEXT
    )') or die($db->lastErrorMsg());

    $db->exec('CREATE TABLE IF NOT EXISTS alerts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        title TEXT DEFAULT "",
        message TEXT,
        type TEXT DEFAULT "info",
        is_active INTEGER DEFAULT 1,
        created_by INTEGER DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )') or die($db->lastErrorMsg());

    // Migrations
    addColumnIfMissing($db, 'users',         'avatar_url',    "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'users',         'is_active',     "INTEGER DEFAULT 1");
    addColumnIfMissing($db, 'users',         'bio',           "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'users',         'favorite',      "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'users',         'hobby',         "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'users',         'onboarded',     "INTEGER DEFAULT 0");
    addColumnIfMissing($db, 'comments',      'parent_id',     "INTEGER DEFAULT NULL");
    addColumnIfMissing($db, 'notifications', 'from_user_id',  "INTEGER DEFAULT NULL");
    addColumnIfMissing($db, 'notifications', 'type',          "TEXT DEFAULT 'info'");
    addColumnIfMissing($db, 'notifications', 'link',          "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'posts',         'image_url',     "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'posts',         'link_url',      "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'posts',         'link_title',    "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'posts',         'link_description', "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'posts',         'link_image',    "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'posts',         'place_slug',    "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'posts',         'place_name',    "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'posts',         'place_address', "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'posts',         'place_tagline', "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'posts',         'place_image',   "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'posts',         'place_price_range', "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'posts',         'place_order_url',   "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'users',         'is_premium',    "INTEGER DEFAULT 0");
    addColumnIfMissing($db, 'users',         'membership_tier', "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'users',         'violation_count', "INTEGER DEFAULT 0");
    addColumnIfMissing($db, 'users',         'is_permanent_ban', "INTEGER DEFAULT 0");
    addColumnIfMissing($db, 'users',         'ban_reason',    "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'users',         'banned_at',     "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'users',         'date_of_birth', "INTEGER DEFAULT 0");
    addColumnIfMissing($db, 'users',         'multi_layer_security', "INTEGER DEFAULT 0");
    addColumnIfMissing($db, 'users',         'spam_filter',   "INTEGER DEFAULT 0");
    addColumnIfMissing($db, 'users',         'google_id',     "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'users',         'is_kids_restricted', "INTEGER DEFAULT 0");
    addColumnIfMissing($db, 'users',         'github_id',     "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'users',         'microsoft_id',  "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'users',         'email_verified', "INTEGER DEFAULT 1");
    addColumnIfMissing($db, 'users',         'verification_token', "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'users',         'banner_url',   "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'users',         'language',     "TEXT DEFAULT 'id'");
    addColumnIfMissing($db, 'users',         'pekerjaan',    "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'public_chat',   'image_url',    "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'public_chat',   'sticker_path', "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'posts',         'sticker_path', "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'users',         'qle',          "INTEGER DEFAULT 0");
    addColumnIfMissing($db, 'users',         'ql_level',     "INTEGER DEFAULT 1");
    addColumnIfMissing($db, 'users',         'checkin_streak', "INTEGER DEFAULT 0");
    addColumnIfMissing($db, 'users',         'last_checkin_date', "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'users',         'ql_timezone',  "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'users',         'ql_tz_locked', "INTEGER DEFAULT 0");
    addColumnIfMissing($db, 'users',         'ql_initial_country', "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'users',         'is_prototype', "INTEGER DEFAULT 0");
    addColumnIfMissing($db, 'users',         'profile_accent', "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'users',         'mood_text',    "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'users',         'hidden_badges', "TEXT DEFAULT '[]'");
    addColumnIfMissing($db, 'users',         'dm_privacy',   "TEXT DEFAULT 'everyone'");
    addColumnIfMissing($db, 'users',         'hide_read_receipt', "INTEGER DEFAULT 0");
    addColumnIfMissing($db, 'users',         'muted_words',  "TEXT DEFAULT '[]'");
    addColumnIfMissing($db, 'users',         'phone_number', "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'users',         'phone_verified', "INTEGER DEFAULT 0");
    addColumnIfMissing($db, 'users',         'verification_method', "TEXT DEFAULT 'email'");
    addColumnIfMissing($db, 'posts',         'images_json',  "TEXT DEFAULT '[]'");
    addColumnIfMissing($db, 'posts',         'thread_root_id', "INTEGER DEFAULT NULL");
    addColumnIfMissing($db, 'posts',         'thread_parent_id', "INTEGER DEFAULT NULL");
    addColumnIfMissing($db, 'posts',         'thread_order', "INTEGER DEFAULT 0");
    addColumnIfMissing($db, 'posts',         'edited_at',    "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'posts',         'status',       "TEXT DEFAULT 'published'");
    addColumnIfMissing($db, 'posts',         'scheduled_at', "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'posts',         'views_count',  "INTEGER DEFAULT 0");
    addColumnIfMissing($db, 'posts',         'link_clicks',  "INTEGER DEFAULT 0");
    addColumnIfMissing($db, 'posts',         'public_code',  "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'posts',         'is_qa',        "INTEGER DEFAULT 0");
    addColumnIfMissing($db, 'posts',         'qa_status',    "TEXT DEFAULT 'open'");
    addColumnIfMissing($db, 'posts',         'qa_solution_id', "INTEGER DEFAULT NULL");
    addColumnIfMissing($db, 'comments',      'is_solution',  "INTEGER DEFAULT 0");
    addColumnIfMissing($db, 'polls',         'expires_at',   "TEXT DEFAULT ''");
    addColumnIfMissing($db, 'messages',      'sender_seen',  "INTEGER DEFAULT 0");
    addColumnIfMissing($db, 'bookmarks',     'folder_id',    "INTEGER DEFAULT NULL");
    $db->exec("UPDATE users SET ql_level = 1 WHERE ql_level IS NULL OR ql_level < 1");

    $db->exec('CREATE TABLE IF NOT EXISTS ql_checkin_logs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        checkin_date TEXT NOT NULL,
        streak_day INTEGER NOT NULL,
        base_qle INTEGER NOT NULL,
        bonus_qle INTEGER NOT NULL DEFAULT 0,
        total_qle INTEGER NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE(user_id, checkin_date)
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS ql_quest_claims (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        quest_key TEXT NOT NULL,
        period_key TEXT NOT NULL,
        base_qle INTEGER NOT NULL,
        bonus_qle INTEGER NOT NULL DEFAULT 0,
        total_qle INTEGER NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE(user_id, quest_key, period_key)
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS ql_daily_progress (
        user_id INTEGER NOT NULL,
        date_key TEXT NOT NULL,
        posts_count INTEGER DEFAULT 0,
        comments_count INTEGER DEFAULT 0,
        likes_given_count INTEGER DEFAULT 0,
        chat_msgs_count INTEGER DEFAULT 0,
        dm_msgs_count INTEGER DEFAULT 0,
        daily_earned_qle INTEGER DEFAULT 0,
        PRIMARY KEY (user_id, date_key)
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS ql_xp_logs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        source TEXT NOT NULL,
        delta_qle INTEGER NOT NULL,
        note TEXT DEFAULT "",
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS moderation_logs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        actor_id INTEGER NOT NULL,
        actor_role TEXT DEFAULT "",
        target_type TEXT NOT NULL,
        target_id INTEGER NOT NULL,
        target_owner_id INTEGER NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS appeals (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER,
        reason TEXT,
        status TEXT DEFAULT "pending",
        admin_note TEXT DEFAULT "",
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        processed_at TEXT DEFAULT ""
    )') or die($db->lastErrorMsg());

    $db->exec('CREATE TABLE IF NOT EXISTS email_otp (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER,
        otp_code TEXT,
        purpose TEXT DEFAULT "login",
        expires_at DATETIME,
        used INTEGER DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS qr_sessions (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        code TEXT UNIQUE,
        token TEXT,
        user_id INTEGER DEFAULT NULL,
        status TEXT DEFAULT "pending",
        device_info TEXT DEFAULT "",
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        expires_at DATETIME,
        approved_at DATETIME DEFAULT NULL
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS user_devices (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER,
        device_name TEXT DEFAULT "",
        browser TEXT DEFAULT "",
        ip_address TEXT DEFAULT "",
        last_login DATETIME DEFAULT CURRENT_TIMESTAMP,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS user_trusted_ips (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER,
        ip_address TEXT DEFAULT "",
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        last_login DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE(user_id, ip_address)
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS supports (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT,
        message TEXT,
        nominal TEXT DEFAULT NULL,
        status TEXT DEFAULT "pending",
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS rate_limits (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        bucket TEXT NOT NULL,
        created_at INTEGER NOT NULL
    )');
    $db->exec('CREATE INDEX IF NOT EXISTS idx_rate_limits_bucket_created ON rate_limits (bucket, created_at)');

    $db->exec('CREATE TABLE IF NOT EXISTS pinned_posts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        post_id INTEGER NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE(user_id, post_id)
    )');
    $db->exec('CREATE INDEX IF NOT EXISTS idx_pinned_posts_user ON pinned_posts (user_id, created_at)');

    $db->exec('CREATE TABLE IF NOT EXISTS bookmark_folders (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        name TEXT NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE(user_id, name)
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS post_analytics_daily (
        post_id INTEGER NOT NULL,
        user_id INTEGER NOT NULL,
        date_key TEXT NOT NULL,
        views INTEGER DEFAULT 0,
        link_clicks INTEGER DEFAULT 0,
        PRIMARY KEY (post_id, date_key)
    )');
    $db->exec('CREATE INDEX IF NOT EXISTS idx_post_analytics_user_date ON post_analytics_daily (user_id, date_key)');

    $db->exec('CREATE TABLE IF NOT EXISTS profile_visits_daily (
        profile_user_id INTEGER NOT NULL,
        date_key TEXT NOT NULL,
        visits INTEGER DEFAULT 0,
        PRIMARY KEY (profile_user_id, date_key)
    )');

    $db->exec('CREATE INDEX IF NOT EXISTS idx_posts_status_created ON posts (status, created_at)');
    $db->exec('CREATE INDEX IF NOT EXISTS idx_posts_thread_root ON posts (thread_root_id, thread_order)');
    $db->exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_posts_public_code ON posts(public_code) WHERE public_code <> ""');
    $db->exec('CREATE INDEX IF NOT EXISTS idx_bookmarks_user_folder ON bookmarks (user_id, folder_id)');

    // Backfill 8-char non-sequential random public_code for existing posts
    $missingCodeRes = $db->query("SELECT id FROM posts WHERE COALESCE(public_code, '') = ''");
    if ($missingCodeRes) {
        $alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
        $upCodeStmt = $db->prepare('UPDATE posts SET public_code = :c WHERE id = :id');
        $chkCodeStmt = $db->prepare('SELECT 1 FROM posts WHERE public_code = :c LIMIT 1');
        while ($mr = $missingCodeRes->fetchArray(SQLITE3_ASSOC)) {
            $pid = (int)$mr['id'];
            $newCode = '';
            for ($attempt = 0; $attempt < 10; $attempt++) {
                $cand = '';
                for ($ci = 0; $ci < 8; $ci++) {
                    $cand .= $alphabet[random_int(0, 61)];
                }
                $chkCodeStmt->bindValue(':c', $cand, SQLITE3_TEXT);
                if (!$chkCodeStmt->execute()?->fetchArray(SQLITE3_NUM)) {
                    $newCode = $cand;
                    break;
                }
            }
            if ($newCode !== '' && $upCodeStmt) {
                $upCodeStmt->bindValue(':c', $newCode, SQLITE3_TEXT);
                $upCodeStmt->bindValue(':id', $pid, SQLITE3_INTEGER);
                $upCodeStmt->execute();
            }
        }
    }

    bootstrapSuperAdmins($db);

    if (!is_dir(STORAGE_DIR)) {
        @mkdir(STORAGE_DIR, 0755, true);
    }
    @file_put_contents($schemaStamp, date('c') . "\n", LOCK_EX);
}

$superadminSeedStamp = STORAGE_DIR . '/superadmin_seed_v1.stamp';
if (!is_file($superadminSeedStamp)) {
    bootstrapSuperAdmins($db);
    if (!is_dir(STORAGE_DIR)) {
        @mkdir(STORAGE_DIR, 0755, true);
    }
    @file_put_contents($superadminSeedStamp, date('c') . "\n", LOCK_EX);
}

$defaultAvatarStamp = STORAGE_DIR . '/default_avatar_backfill_v1.stamp';
if (!is_file($defaultAvatarStamp)) {
    try {
        $emptyAvRes = $db->query("SELECT id FROM users WHERE COALESCE(TRIM(avatar_url), '') = ''");
        if ($emptyAvRes) {
            $upAvStmt = $db->prepare('UPDATE users SET avatar_url = :a WHERE id = :id');
            while ($avRow = $emptyAvRes->fetchArray(SQLITE3_ASSOC)) {
                if ($upAvStmt) {
                    $upAvStmt->bindValue(':a', generateDefaultAvatarUrl(), SQLITE3_TEXT);
                    $upAvStmt->bindValue(':id', (int)$avRow['id'], SQLITE3_INTEGER);
                    $upAvStmt->execute();
                }
            }
        }
        if (!is_dir(STORAGE_DIR)) {
            @mkdir(STORAGE_DIR, 0755, true);
        }
        @file_put_contents($defaultAvatarStamp, date('c') . "\n", LOCK_EX);
    } catch (Throwable) {
    }
}

function getFileMimeType(string $path): string {
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($path);
        if ($mime) return $mime;
    }
    if (function_exists('mime_content_type')) {
        $mime = mime_content_type($path);
        if ($mime) return $mime;
    }
    if (function_exists('exif_imagetype')) {
        $map = [
            IMAGETYPE_JPEG => 'image/jpeg',
            IMAGETYPE_PNG  => 'image/png',
            IMAGETYPE_GIF  => 'image/gif',
            IMAGETYPE_WEBP => 'image/webp',
        ];
        $type = @exif_imagetype($path);
        if ($type !== false && isset($map[$type])) return $map[$type];
    }
    return 'application/octet-stream';
}

/**
 * Validate uploaded filename against executable/double extensions (e.g. shell.jpg.php, shell.php.jpg).
 *
 * @return array{valid:bool, ext:string, error:string}
 */
function validateImageUploadFilename(string $rawName, array $allowedExts = ['jpg', 'jpeg', 'jfif', 'png', 'gif', 'webp']): array {
    if ($rawName === '' || str_contains($rawName, "\0")) {
        return ['valid' => false, 'ext' => '', 'error' => 'Nama file tidak valid.'];
    }
    $base = basename(str_replace('\\', '/', $rawName));
    if ($base === '' || $base === '.' || $base === '..') {
        return ['valid' => false, 'ext' => '', 'error' => 'Nama file tidak valid.'];
    }
    $parts = explode('.', $base);
    if (count($parts) < 2) {
        return ['valid' => false, 'ext' => '', 'error' => 'File harus memiliki ekstensi gambar yang valid (JPG, PNG, GIF, WebP).'];
    }
    $ext = strtolower((string)array_pop($parts));
    if (!in_array($ext, $allowedExts, true)) {
        return ['valid' => false, 'ext' => $ext, 'error' => 'Ekstensi file tidak diizinkan. Hanya JPG, PNG, GIF, atau WebP.'];
    }
    $dangerousSegments = [
        'php', 'php2', 'php3', 'php4', 'php5', 'php7', 'php8', 'pht', 'phtml', 'phar', 'phps',
        'shtml', 'cgi', 'pl', 'py', 'rb', 'sh', 'bash', 'exe', 'bat', 'cmd', 'com', 'dll',
        'jsp', 'jspx', 'asp', 'aspx', 'svg', 'html', 'htm', 'xhtml', 'js', 'mjs', 'htaccess'
    ];
    foreach ($parts as $seg) {
        $cleanSeg = strtolower(trim($seg));
        if ($cleanSeg !== '' && in_array($cleanSeg, $dangerousSegments, true)) {
            return ['valid' => false, 'ext' => $ext, 'error' => 'Nama file mengandung ekstensi berbahaya dan ditolak.'];
        }
    }
    return ['valid' => true, 'ext' => $ext, 'error' => ''];
}

/**
 * Verify true binary image structure via finfo, getimagesize(), and magic bytes.
 *
 * @return array{valid:bool, mime:string, width:int, height:int, error:string}
 */
function detectVerifiedImageMeta(string $tmpName): array {
    if (!is_file($tmpName) || filesize($tmpName) === 0) {
        return ['valid' => false, 'mime' => '', 'width' => 0, 'height' => 0, 'error' => 'File gambar kosong atau tidak valid.'];
    }
    $finfoMime = getFileMimeType($tmpName);
    $imgInfo = @getimagesize($tmpName);
    if (!is_array($imgInfo) || empty($imgInfo[0]) || empty($imgInfo[1]) || empty($imgInfo[2])) {
        return ['valid' => false, 'mime' => $finfoMime, 'width' => 0, 'height' => 0, 'error' => 'File bukan gambar asli yang valid.'];
    }
    $width = (int)$imgInfo[0];
    $height = (int)$imgInfo[1];
    if ($width < 1 || $height < 1 || $width > 16384 || $height > 16384) {
        return ['valid' => false, 'mime' => $finfoMime, 'width' => $width, 'height' => $height, 'error' => 'Dimensi gambar tidak valid.'];
    }
    $typeMap = [
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_PNG  => 'image/png',
        IMAGETYPE_GIF  => 'image/gif',
        IMAGETYPE_WEBP => 'image/webp',
    ];
    $detectedMime = $typeMap[$imgInfo[2]] ?? '';
    if ($detectedMime === '') {
        return ['valid' => false, 'mime' => $finfoMime, 'width' => $width, 'height' => $height, 'error' => 'Format gambar tidak didukung.'];
    }
    if ($finfoMime !== 'application/octet-stream' && $finfoMime !== $detectedMime) {
        return ['valid' => false, 'mime' => $finfoMime, 'width' => $width, 'height' => $height, 'error' => 'Signature file tidak cocok dengan format gambar asli.'];
    }
    $head = @file_get_contents($tmpName, false, null, 0, 16);
    if (!is_string($head) || strlen($head) < 4) {
        return ['valid' => false, 'mime' => $detectedMime, 'width' => $width, 'height' => $height, 'error' => 'Header file gambar rusak.'];
    }
    if ($detectedMime === 'image/jpeg' && substr($head, 0, 3) !== "\xFF\xD8\xFF") {
        return ['valid' => false, 'mime' => $detectedMime, 'width' => $width, 'height' => $height, 'error' => 'Header JPEG tidak valid.'];
    }
    if ($detectedMime === 'image/png' && substr($head, 0, 8) !== "\x89PNG\r\n\x1A\n") {
        return ['valid' => false, 'mime' => $detectedMime, 'width' => $width, 'height' => $height, 'error' => 'Header PNG tidak valid.'];
    }
    if ($detectedMime === 'image/gif' && !str_starts_with($head, 'GIF87a') && !str_starts_with($head, 'GIF89a')) {
        return ['valid' => false, 'mime' => $detectedMime, 'width' => $width, 'height' => $height, 'error' => 'Header GIF tidak valid.'];
    }
    if ($detectedMime === 'image/webp' && (substr($head, 0, 4) !== 'RIFF' || substr($head, 8, 4) !== 'WEBP')) {
        return ['valid' => false, 'mime' => $detectedMime, 'width' => $width, 'height' => $height, 'error' => 'Header WebP tidak valid.'];
    }
    return ['valid' => true, 'mime' => $detectedMime, 'width' => $width, 'height' => $height, 'error' => ''];
}

/**
 * Decode and cleanly re-encode static JPEG/PNG/WebP images via GD to strip metadata/polyglot payloads.
 */
function reencodeVerifiedImage(string $tmpName, string $mimeType, string $destPath): bool {
    if ($mimeType === 'image/jpeg' && function_exists('imagecreatefromjpeg') && function_exists('imagejpeg')) {
        $src = @imagecreatefromjpeg($tmpName);
        if (!$src) return false;
        if (function_exists('exif_read_data')) {
            $exif = @exif_read_data($tmpName);
            $orientation = (int)($exif['Orientation'] ?? 1);
            if ($orientation === 3) {
                $src = imagerotate($src, 180, 0) ?: $src;
            } elseif ($orientation === 6) {
                $src = imagerotate($src, -90, 0) ?: $src;
            } elseif ($orientation === 8) {
                $src = imagerotate($src, 90, 0) ?: $src;
            }
        }
        $ok = @imagejpeg($src, $destPath, 88);
        imagedestroy($src);
        return $ok && is_file($destPath);
    }
    if ($mimeType === 'image/png' && function_exists('imagecreatefrompng') && function_exists('imagepng')) {
        $src = @imagecreatefrompng($tmpName);
        if (!$src) return false;
        imagealphablending($src, false);
        imagesavealpha($src, true);
        $ok = @imagepng($src, $destPath, 6);
        imagedestroy($src);
        return $ok && is_file($destPath);
    }
    if ($mimeType === 'image/webp' && function_exists('imagecreatefromwebp') && function_exists('imagewebp')) {
        $src = @imagecreatefromwebp($tmpName);
        if (!$src) return false;
        imagealphablending($src, false);
        imagesavealpha($src, true);
        $ok = @imagewebp($src, $destPath, 86);
        imagedestroy($src);
        return $ok && is_file($destPath);
    }
    return false;
}

/**
 * Resize (if needed) and encode a static JPEG/PNG/WebP image to WebP using GD.
 * Keeps original dimensions if the shorter side is already <= $targetShortSide.
 */
function saveResizedWebpImage(string $srcPath, string $mimeType, string $destPath, int $targetShortSide = 0, int $quality = 82): bool {
    if (!function_exists('imagewebp') || !is_file($srcPath)) {
        return false;
    }

    $src = null;
    if ($mimeType === 'image/jpeg' && function_exists('imagecreatefromjpeg')) {
        $src = @imagecreatefromjpeg($srcPath);
        if ($src && function_exists('exif_read_data')) {
            $exif = @exif_read_data($srcPath);
            $orientation = (int)($exif['Orientation'] ?? 1);
            if ($orientation === 3) {
                $src = imagerotate($src, 180, 0) ?: $src;
            } elseif ($orientation === 6) {
                $src = imagerotate($src, -90, 0) ?: $src;
            } elseif ($orientation === 8) {
                $src = imagerotate($src, 90, 0) ?: $src;
            }
        }
    } elseif ($mimeType === 'image/png' && function_exists('imagecreatefrompng')) {
        $src = @imagecreatefrompng($srcPath);
    } elseif ($mimeType === 'image/webp' && function_exists('imagecreatefromwebp')) {
        $src = @imagecreatefromwebp($srcPath);
    }

    if (!$src) {
        return false;
    }

    if (function_exists('imageistruecolor') && !imageistruecolor($src) && function_exists('imagepalettetotruecolor')) {
        imagepalettetotruecolor($src);
    }

    $srcW = imagesx($src);
    $srcH = imagesy($src);
    if ($srcW <= 0 || $srcH <= 0) {
        imagedestroy($src);
        return false;
    }

    $dstW = $srcW;
    $dstH = $srcH;
    $shortSide = min($srcW, $srcH);
    if ($targetShortSide > 0 && $shortSide > $targetShortSide) {
        $scale = $targetShortSide / $shortSide;
        $dstW = max(1, (int)round($srcW * $scale));
        $dstH = max(1, (int)round($srcH * $scale));
    }

    $dst = imagecreatetruecolor($dstW, $dstH);
    if (!$dst) {
        imagedestroy($src);
        return false;
    }

    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
    imagefilledrectangle($dst, 0, 0, $dstW, $dstH, $transparent);

    $ok = imagecopyresampled($dst, $src, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
    $saved = $ok ? @imagewebp($dst, $destPath, $quality) : false;

    imagedestroy($dst);
    imagedestroy($src);

    return $saved && is_file($destPath);
}

function handleImageUpload(array $file, bool $allowGif = false, int $maxSize = MAX_UPLOAD_SIZE, array $options = []): array {
    $result = ['success' => false, 'path' => '', 'error' => ''];

    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $result['error'] = 'Upload failed with error code: ' . ($file['error'] ?? 'unknown');
        return $result;
    }

    $nameCheck = validateImageUploadFilename((string)($file['name'] ?? ''));
    if (!$nameCheck['valid']) {
        $result['error'] = $nameCheck['error'];
        return $result;
    }

    $tmpName = (string)($file['tmp_name'] ?? '');
    $isCli = php_sapi_name() === 'cli';
    if ($tmpName === '' || (!$isCli && !is_uploaded_file($tmpName)) || !is_file($tmpName)) {
        $result['error'] = 'Invalid uploaded file.';
        return $result;
    }

    $actualSize = @filesize($tmpName);
    if ($actualSize === false || $actualSize <= 0) {
        $result['error'] = 'Uploaded image file is empty.';
        return $result;
    }
    if ($actualSize > $maxSize || ((int)($file['size'] ?? 0) > $maxSize)) {
        $mb = rtrim(rtrim(number_format($maxSize / (1024 * 1024), 2, '.', ''), '0'), '.');
        $result['error'] = 'File size must be less than ' . $mb . 'MB.';
        return $result;
    }

    $meta = detectVerifiedImageMeta($tmpName);
    if (!$meta['valid']) {
        $result['error'] = $meta['error'] !== '' ? $meta['error'] : 'File bukan gambar asli yang valid.';
        return $result;
    }
    $mimeType = $meta['mime'];

    $extExpectedMime = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'jfif' => 'image/jpeg',
        'png'  => 'image/png',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
    ];
    if (($extExpectedMime[$nameCheck['ext']] ?? '') !== $mimeType) {
        $result['error'] = 'Ekstensi file tidak cocok dengan format gambar aslinya.';
        return $result;
    }

    $isGif = $mimeType === 'image/gif';

    if ($isGif && !$allowGif) {
        $result['error'] = 'GIF upload is only available for premium users.';
        return $result;
    }

    if (!in_array($mimeType, ALLOWED_IMAGE_TYPES, true)) {
        $result['error'] = 'Only image files (JPEG, PNG, GIF, WebP) are allowed.';
        return $result;
    }

    $relParts = [];
    $subDir = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($options['sub_dir'] ?? ''));
    if ($subDir !== '') {
        $relParts[] = $subDir;
    }
    if (!empty($options['date_partition'])) {
        // Use UTC so directory rollovers are consistent worldwide.
        $relParts[] = gmdate('Y/m/d');
    }
    $relDir = $relParts ? (implode('/', $relParts) . '/') : '';
    $targetDir = UPLOAD_DIR . $relDir;
    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
        $result['error'] = 'Failed to create upload directory.';
        return $result;
    }

    $hashName = bin2hex(random_bytes(16));
    $targetWebpP = (int)($options['target_webp_p'] ?? 0);
    if (!$isGif && $targetWebpP > 0 && function_exists('imagewebp')) {
        $filename = $hashName . '.webp';
        $targetPath = $targetDir . $filename;
        if (saveResizedWebpImage($tmpName, $mimeType, $targetPath, $targetWebpP)) {
            $result['success'] = true;
            $result['path'] = 'uploads/' . $relDir . $filename;
            return $result;
        }
    }

    $mimeExtMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
    $extension = $mimeExtMap[$mimeType] ?? '';
    if ($extension === '') {
        $result['error'] = 'Unsupported image format.';
        return $result;
    }

    $filename = $hashName . '.' . $extension;
    $targetPath = $targetDir . $filename;

    if ($isGif) {
        if (function_exists('imagecreatefromgif')) {
            $gifRes = @imagecreatefromgif($tmpName);
            if (!$gifRes) {
                $result['error'] = 'File GIF tidak valid atau rusak.';
                return $result;
            }
            imagedestroy($gifRes);
        }
        $rawGif = @file_get_contents($tmpName);
        if (!is_string($rawGif) || stripos($rawGif, '<?php') !== false || str_contains($rawGif, '<?=')) {
            $result['error'] = 'File GIF ditolak karena mengandung konten mencurigakan.';
            return $result;
        }
        $moved = $isCli && !is_uploaded_file($tmpName)
            ? @copy($tmpName, $targetPath)
            : @move_uploaded_file($tmpName, $targetPath);
        if ($moved) {
            $result['success'] = true;
            $result['path'] = 'uploads/' . $relDir . $filename;
        } else {
            $result['error'] = 'Failed to save uploaded file.';
        }
        return $result;
    }

    if (reencodeVerifiedImage($tmpName, $mimeType, $targetPath)) {
        $result['success'] = true;
        $result['path'] = 'uploads/' . $relDir . $filename;
    } else {
        $result['error'] = 'File bukan gambar valid atau gagal diproses.';
    }

    return $result;
}
// End of image helpers (migrations moved to schema_v1.stamp block above)

$maintenance_mode = (int)$db->querySingle("SELECT value FROM settings WHERE key='maintenance_mode'") === 1;

function isMaintenanceMode(SQLite3 $db): bool {
    $result = $db->querySingle("SELECT value FROM settings WHERE key='maintenance_mode'");
    return $result === '1';
}

function hasAdminMaintenanceBypass(?string $role, ?string $tier = ''): bool {
    $r = strtolower(trim((string)$role));
    $t = strtolower(trim((string)$tier));
    return in_array($r, ['admin', 'superadmin', 'developer', 'moderator', 'super'], true) || $t === 'super';
}

function shouldShowMaintenance(SQLite3 $db): bool {
    if (!isMaintenanceMode($db)) return false;
    if (!isset($_SESSION['user_id'])) return true;
    $user_id = (int)$_SESSION['user_id'];
    $stmt = $db->prepare("SELECT role, membership_tier, is_active FROM users WHERE id = :id LIMIT 1");
    $row = false;
    if ($stmt) {
        $stmt->bindValue(':id', $user_id, SQLITE3_INTEGER);
        $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    }
    if (!$row && !empty($_SESSION['username']) && !empty($_SESSION['role'])) {
        $uStmt = $db->prepare("SELECT role, membership_tier, is_active FROM users WHERE LOWER(username) = LOWER(:u) LIMIT 1");
        if ($uStmt) {
            $uStmt->bindValue(':u', (string)$_SESSION['username'], SQLITE3_TEXT);
            $uCandidate = $uStmt->execute()->fetchArray(SQLITE3_ASSOC);
            if ($uCandidate && strtolower((string)($uCandidate['role'] ?? '')) === strtolower((string)$_SESSION['role'])) {
                $row = $uCandidate;
            }
        }
    }
    if (!$row || (int)($row['is_active'] ?? 1) !== 1) return true;
    // Exempt all admin/staff & Super Moderator badge holders (admin, superadmin, moderator, super)
    if (hasAdminMaintenanceBypass($row['role'] ?? '', $row['membership_tier'] ?? '')) {
        return false;
    }
    return true;
}

function setMaintenanceMode(SQLite3 $db, bool $enabled): void {
    $value = $enabled ? '1' : '0';
    $stmt = $db->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('maintenance_mode', :v)");
    $stmt->bindValue(':v', $value);
    $stmt->execute();
}

// ── Analytics Database ─────────────────────────────────────────────────────────
$analyticsDbPath = ROOT . '/analytic_data.db';
$analytics_db = new SQLite3($analyticsDbPath);
$analytics_db->busyTimeout(3000);
$analytics_db->exec('PRAGMA journal_mode=WAL');

$analyticsStamp = STORAGE_DIR . '/analytics_v1.stamp';
if (needsSchemaInit($analytics_db, $analyticsDbPath, $analyticsStamp, 'analytics_sessions')) {
    $analytics_db->exec('CREATE TABLE IF NOT EXISTS analytics_sessions (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER,
        browser TEXT DEFAULT "",
        device TEXT DEFAULT "",
        os TEXT DEFAULT "",
        ip_address TEXT DEFAULT "",
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )');
    $analytics_db->exec('CREATE TABLE IF NOT EXISTS analytics_aggregated (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        date TEXT,
        metric_type TEXT,
        metric_key TEXT,
        metric_value TEXT,
        count INTEGER DEFAULT 0,
        UNIQUE(date, metric_type, metric_key, metric_value)
    )');
    if (!is_dir(STORAGE_DIR)) {
        @mkdir(STORAGE_DIR, 0755, true);
    }
    @file_put_contents($analyticsStamp, date('c') . "\n", LOCK_EX);
}

// Reconcile logged-in session ID/role against DB (handles re-seeded accounts with changed row ID)
if (!empty($_SESSION['user_id'])) {
    $sessUid = (int)$_SESSION['user_id'];
    $sStmt = $db->prepare("SELECT id, username, role, avatar_url, is_active FROM users WHERE id = :id LIMIT 1");
    $sRow = false;
    if ($sStmt) {
        $sStmt->bindValue(':id', $sessUid, SQLITE3_INTEGER);
        $sRow = $sStmt->execute()->fetchArray(SQLITE3_ASSOC);
    }
    if (!$sRow && !empty($_SESSION['username']) && !empty($_SESSION['role'])) {
        $uStmt = $db->prepare("SELECT id, username, role, avatar_url, is_active FROM users WHERE LOWER(username) = LOWER(:u) LIMIT 1");
        if ($uStmt) {
            $uStmt->bindValue(':u', (string)$_SESSION['username'], SQLITE3_TEXT);
            $uRow = $uStmt->execute()->fetchArray(SQLITE3_ASSOC);
            if ($uRow && (int)($uRow['is_active'] ?? 0) === 1 && strtolower((string)($uRow['role'] ?? '')) === strtolower((string)$_SESSION['role'])) {
                $sRow = $uRow;
                $_SESSION['user_id'] = (int)$uRow['id'];
                $_SESSION['username'] = $uRow['username'];
                $_SESSION['avatar_url'] = $uRow['avatar_url'] ?? ($_SESSION['avatar_url'] ?? '');
            }
        }
    }
    if ($sRow && isset($sRow['role'])) {
        $_SESSION['role'] = $sRow['role'];
    }
}
