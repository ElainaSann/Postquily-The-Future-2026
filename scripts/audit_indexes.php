<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "CLI only.\n";
    exit(1);
}

$postquilyRoot = dirname(__DIR__);
$dataDbPath = $postquilyRoot . '/data.db';
$lamanDbPath = dirname($postquilyRoot) . '/lamankita-order/database/database.sqlite';

$options = getopt('', ['dry-run', 'help']);
if (isset($options['help'])) {
    echo "Usage: php scripts/audit_indexes.php [--dry-run]\n";
    exit(0);
}
$dryRun = array_key_exists('dry-run', $options);

$sqliteBin = findSqlite3Binary();
$hasPhpSqlite3 = class_exists('SQLite3');

if (!$hasPhpSqlite3 && $sqliteBin === null) {
    fwrite(STDERR, "ERROR: Neither PHP SQLite3 extension nor /usr/bin/sqlite3 binary is available.\n");
    exit(1);
}

if (!is_file($dataDbPath)) {
    fwrite(STDERR, "ERROR: Postquily data.db not found at {$dataDbPath}\n");
    exit(1);
}

$desiredPostquilyIndexes = [
    'idx_posts_user_created' => 'CREATE INDEX IF NOT EXISTS idx_posts_user_created ON posts(user_id, created_at)',
    'idx_comments_post_parent' => 'CREATE INDEX IF NOT EXISTS idx_comments_post_parent ON comments(post_id, parent_id)',
    'idx_likes_post_user' => 'CREATE INDEX IF NOT EXISTS idx_likes_post_user ON likes(post_id, user_id)',
    'idx_reposts_post_user' => 'CREATE INDEX IF NOT EXISTS idx_reposts_post_user ON reposts(post_id, user_id)',
    'idx_bookmarks_post_user' => 'CREATE INDEX IF NOT EXISTS idx_bookmarks_post_user ON bookmarks(post_id, user_id)',
    'idx_follows_pair' => 'CREATE INDEX IF NOT EXISTS idx_follows_pair ON follows(follower_id, following_id)',
    'idx_notifications_user_read_created' => 'CREATE INDEX IF NOT EXISTS idx_notifications_user_read_created ON notifications(user_id, is_read, created_at)',
    'idx_messages_pair_created' => 'CREATE INDEX IF NOT EXISTS idx_messages_pair_created ON messages(sender_id, receiver_id, created_at)',
    'idx_poll_votes_poll_user' => 'CREATE INDEX IF NOT EXISTS idx_poll_votes_poll_user ON poll_votes(poll_id, user_id)',
];

echo "======================================================================\n";
echo "SQLite Index & EXPLAIN QUERY PLAN Audit (" . gmdate('c') . ")\n";
echo "Driver: " . ($hasPhpSqlite3 ? 'PHP SQLite3' : 'CLI sqlite3 (' . $sqliteBin . ')') . ($dryRun ? ' [DRY-RUN]' : '') . "\n";
echo "======================================================================\n\n";

// 1. Inspect and apply hot-path indexes on Postquily data.db
echo "[1] Postquily data.db Index Audit\n";
echo str_repeat('-', 70) . "\n";

$existingBefore = listSqliteIndexes($dataDbPath, $hasPhpSqlite3, $sqliteBin);
echo "Existing non-auto indexes before: " . count($existingBefore) . "\n";

$appliedCount = 0;
$alreadyPresentCount = 0;

foreach ($desiredPostquilyIndexes as $indexName => $ddl) {
    $exists = array_key_exists($indexName, $existingBefore);
    if ($exists) {
        $alreadyPresentCount++;
        echo "  [EXISTS] {$indexName}\n";
        continue;
    }

    if ($dryRun) {
        echo "  [DRY-RUN] Would apply: {$ddl}\n";
        continue;
    }

    executeSqliteStatement($dataDbPath, $ddl . ';', $hasPhpSqlite3, $sqliteBin);
    $appliedCount++;
    echo "  [CREATED] {$indexName}\n";
}

if (!$dryRun && $appliedCount > 0) {
    executeSqliteStatement($dataDbPath, 'ANALYZE;', $hasPhpSqlite3, $sqliteBin);
}

echo sprintf(
    "Summary: %d already present, %d created%s.\n\n",
    $alreadyPresentCount,
    $appliedCount,
    $dryRun ? ' (dry-run)' : ''
);

// 2. EXPLAIN QUERY PLAN on Postquily data.db core queries
echo "[2] Postquily data.db EXPLAIN QUERY PLAN Report\n";
echo str_repeat('-', 70) . "\n";

$postquilyQueries = [
    'User profile feed (posts by user_id + created_at)' =>
        'SELECT p.*, u.username FROM posts p JOIN users u ON p.user_id = u.id WHERE p.user_id = 1 ORDER BY p.created_at DESC LIMIT 10',
    'Comments thread lookup (post_id + parent_id)' =>
        'SELECT c.*, u.username FROM comments c JOIN users u ON c.user_id = u.id WHERE c.post_id = 1 AND c.parent_id IS NULL ORDER BY c.created_at ASC',
    'Like existence check (post_id + user_id)' =>
        'SELECT id FROM likes WHERE post_id = 1 AND user_id = 1 LIMIT 1',
    'Repost existence check (post_id + user_id)' =>
        'SELECT id FROM reposts WHERE post_id = 1 AND user_id = 1 LIMIT 1',
    'Bookmark existence check (post_id + user_id)' =>
        'SELECT id FROM bookmarks WHERE post_id = 1 AND user_id = 1 LIMIT 1',
    'Follow relation check (follower_id + following_id)' =>
        'SELECT id FROM follows WHERE follower_id = 1 AND following_id = 2 LIMIT 1',
    'Unread notifications feed (user_id + is_read + created_at)' =>
        'SELECT id, type, message, created_at FROM notifications WHERE user_id = 1 AND is_read = 0 ORDER BY created_at DESC LIMIT 20',
    'DM conversation messages (sender_id + receiver_id + created_at)' =>
        'SELECT id, content, created_at FROM messages WHERE sender_id = 1 AND receiver_id = 2 ORDER BY created_at DESC LIMIT 100',
    'Poll vote check (poll_id + user_id)' =>
        'SELECT option_index FROM poll_votes WHERE poll_id = 1 AND user_id = 1 LIMIT 1',
];

printExplainReport($dataDbPath, $postquilyQueries, $hasPhpSqlite3, $sqliteBin);

// 3. EXPLAIN QUERY PLAN on LamanKita Order database.sqlite
echo "\n[3] LamanKita Order database.sqlite Index & EXPLAIN QUERY PLAN Report\n";
echo str_repeat('-', 70) . "\n";

if (!is_file($lamanDbPath)) {
    echo "  [WARN] LamanKita database.sqlite not found at {$lamanDbPath}; skipping.\n";
    exit(0);
}

$lamanIndexes = listSqliteIndexes($lamanDbPath, $hasPhpSqlite3, $sqliteBin);
$expectedLamanIndexes = [
    'idx_orders_rest_status_created',
    'idx_order_items_order_id',
    'idx_payments_order_status',
    'idx_inventory_movements_rest_ing_created',
    'idx_activity_logs_rest_created',
    'idx_products_rest_active_cat',
];

echo "Migration 009 index status:\n";
foreach ($expectedLamanIndexes as $idxName) {
    $present = array_key_exists($idxName, $lamanIndexes);
    echo sprintf("  [%s] %s\n", $present ? 'OK' : 'MISSING', $idxName);
}
echo "\n";

$lamanQueries = [
    'POS/Kitchen active orders (restaurant_id + status + created_at)' =>
        "SELECT id, order_number, status, total_amount, created_at FROM orders WHERE restaurant_id = 1 AND status = 'pending' ORDER BY created_at DESC LIMIT 50",
    'Order items lookup (order_id)' =>
        'SELECT id, product_name, quantity, subtotal FROM order_items WHERE order_id = 1 ORDER BY id ASC',
    'Payment status lookup (order_id + status)' =>
        "SELECT id, payment_method, status, amount_paid FROM payments WHERE order_id = 1 AND status = 'paid' LIMIT 1",
    'POS active menu products (restaurant_id + is_active + category_id)' =>
        'SELECT id, name, price FROM products WHERE restaurant_id = 1 AND is_active = 1 AND category_id = 1',
    'Inventory movement history (restaurant_id + ingredient_id + created_at)' =>
        'SELECT id, type, quantity, created_at FROM inventory_movements WHERE restaurant_id = 1 AND ingredient_id = 1 ORDER BY created_at DESC LIMIT 50',
    'Activity log audit trail (restaurant_id + created_at)' =>
        'SELECT id, action, description, created_at FROM activity_logs WHERE restaurant_id = 1 ORDER BY created_at DESC LIMIT 50',
];

printExplainReport($lamanDbPath, $lamanQueries, $hasPhpSqlite3, $sqliteBin);

echo "\nAudit complete.\n";
exit(0);

function findSqlite3Binary(): ?string
{
    foreach (['/usr/bin/sqlite3', '/usr/local/bin/sqlite3'] as $candidate) {
        if (is_file($candidate) && is_executable($candidate)) {
            return $candidate;
        }
    }
    $resolved = trim((string) @shell_exec('command -v sqlite3 2>/dev/null'));
    if ($resolved !== '' && is_file($resolved) && is_executable($resolved)) {
        return $resolved;
    }
    return null;
}

/**
 * @return array<string, string>
 */
function listSqliteIndexes(string $dbPath, bool $hasPhpSqlite3, ?string $sqliteBin): array
{
    $sql = "SELECT name, COALESCE(sql, '') AS ddl FROM sqlite_master WHERE type='index' AND name NOT LIKE 'sqlite_autoindex_%' ORDER BY name ASC";
    $rows = querySqliteRows($dbPath, $sql, $hasPhpSqlite3, $sqliteBin);
    $map = [];
    foreach ($rows as $row) {
        $name = (string) ($row['name'] ?? '');
        if ($name !== '') {
            $map[$name] = (string) ($row['ddl'] ?? '');
        }
    }
    return $map;
}

function executeSqliteStatement(string $dbPath, string $sql, bool $hasPhpSqlite3, ?string $sqliteBin): void
{
    if ($hasPhpSqlite3) {
        $conn = new SQLite3($dbPath);
        $conn->busyTimeout(5000);
        if (!$conn->exec($sql)) {
            $err = $conn->lastErrorMsg();
            $conn->close();
            throw new RuntimeException("SQLite3 exec failed: {$err}");
        }
        $conn->close();
        return;
    }

    $cmd = escapeshellarg((string) $sqliteBin)
        . ' -cmd ' . escapeshellarg('.timeout 5000')
        . ' ' . escapeshellarg($dbPath)
        . ' ' . escapeshellarg($sql)
        . ' 2>&1';
    $output = [];
    $code = 1;
    exec($cmd, $output, $code);
    if ($code !== 0) {
        throw new RuntimeException('sqlite3 CLI failed: ' . implode("\n", $output));
    }
}

/**
 * @return array<int, array<string, mixed>>
 */
function querySqliteRows(string $dbPath, string $sql, bool $hasPhpSqlite3, ?string $sqliteBin): array
{
    if ($hasPhpSqlite3) {
        $conn = new SQLite3($dbPath, SQLITE3_OPEN_READONLY);
        $conn->busyTimeout(5000);
        $res = $conn->query($sql);
        $rows = [];
        if ($res !== false) {
            while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
                $rows[] = $row;
            }
        }
        $conn->close();
        return $rows;
    }

    $cmd = escapeshellarg((string) $sqliteBin)
        . ' -readonly -json '
        . escapeshellarg($dbPath)
        . ' ' . escapeshellarg($sql)
        . ' 2>&1';
    $output = [];
    $code = 1;
    exec($cmd, $output, $code);
    if ($code !== 0) {
        throw new RuntimeException('sqlite3 CLI query failed: ' . implode("\n", $output));
    }
    $raw = trim(implode("\n", $output));
    if ($raw === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

/**
 * @return array<int, string>
 */
function fetchExplainPlanLines(string $dbPath, string $sql, bool $hasPhpSqlite3, ?string $sqliteBin): array
{
    if ($hasPhpSqlite3) {
        $rows = querySqliteRows($dbPath, 'EXPLAIN QUERY PLAN ' . $sql, true, $sqliteBin);
        $lines = [];
        foreach ($rows as $row) {
            $detail = trim((string) ($row['detail'] ?? ''));
            if ($detail !== '') {
                $lines[] = $detail;
            }
        }
        return $lines;
    }

    $cmd = escapeshellarg((string) $sqliteBin)
        . ' -readonly '
        . escapeshellarg($dbPath)
        . ' ' . escapeshellarg('EXPLAIN QUERY PLAN ' . $sql)
        . ' 2>&1';
    $output = [];
    $code = 1;
    exec($cmd, $output, $code);
    if ($code !== 0) {
        throw new RuntimeException('sqlite3 EXPLAIN QUERY PLAN failed: ' . implode("\n", $output));
    }

    $lines = [];
    foreach ($output as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || strtoupper($trimmed) === 'QUERY PLAN') {
            continue;
        }
        $lines[] = $trimmed;
    }
    return $lines;
}

/**
 * @param array<string, string> $queries
 */
function printExplainReport(string $dbPath, array $queries, bool $hasPhpSqlite3, ?string $sqliteBin): void
{
    foreach ($queries as $label => $sql) {
        echo "Query: {$label}\n";
        echo "  SQL: {$sql}\n";
        try {
            $planLines = fetchExplainPlanLines($dbPath, $sql, $hasPhpSqlite3, $sqliteBin);
            $usesIndex = false;
            $hasFullScan = false;
            foreach ($planLines as $detail) {
                if (stripos($detail, 'USING INDEX') !== false || stripos($detail, 'USING COVERING INDEX') !== false || stripos($detail, 'USING INTEGER PRIMARY KEY') !== false) {
                    $usesIndex = true;
                }
                if (preg_match('/\bSCAN\b/i', $detail) === 1 && stripos($detail, 'USING COVERING INDEX') === false) {
                    $hasFullScan = true;
                }
                echo "  PLAN: {$detail}\n";
            }
            $verdict = !empty($planLines)
                ? ($usesIndex && !$hasFullScan ? 'INDEXED' : ($usesIndex ? 'INDEXED+SCAN' : 'FULL_SCAN'))
                : 'NO_PLAN';
            echo "  VERDICT: {$verdict}\n\n";
        } catch (Throwable $e) {
            echo "  ERROR: " . $e->getMessage() . "\n\n";
        }
    }
}
