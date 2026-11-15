<?php
declare(strict_types=1);

/**
 * LeaderboardService: Multi-board global & seasonal rankings for Postquily:
 * 1) Top QL Level
 * 2) Top QLE Experience
 * 3) Top Check-in Streak (active streak verification across user timezones)
 * 4) Top FCP Mingguan (live weekly standings, no weekly log archive)
 * 5) Top FCP Tahunan (yearly standings & audit logs starting from 2026+)
 */

function ensureLeaderboardSchema(SQLite3 $db): void {
    static $doneByDb = [];
    $id = spl_object_id($db);
    if (isset($doneByDb[$id])) {
        return;
    }
    $doneByDb[$id] = true;

    if (function_exists('ensureFactionSchema')) {
        ensureFactionSchema($db);
    }

    $cols = [];
    $res = @$db->query('PRAGMA table_info(users)');
    while ($res && ($row = $res->fetchArray(SQLITE3_ASSOC))) {
        $cols[(string)($row['name'] ?? '')] = true;
    }
    $optionalUserCols = [
        'is_active' => 'ALTER TABLE users ADD COLUMN is_active INTEGER DEFAULT 1',
        'is_permanent_ban' => 'ALTER TABLE users ADD COLUMN is_permanent_ban INTEGER DEFAULT 0',
        'avatar_url' => 'ALTER TABLE users ADD COLUMN avatar_url TEXT DEFAULT ""',
        'ql_timezone' => 'ALTER TABLE users ADD COLUMN ql_timezone TEXT DEFAULT "Asia/Jakarta"',
        'last_checkin_date' => 'ALTER TABLE users ADD COLUMN last_checkin_date TEXT DEFAULT ""',
        'checkin_streak' => 'ALTER TABLE users ADD COLUMN checkin_streak INTEGER DEFAULT 0',
    ];
    foreach ($optionalUserCols as $col => $ddl) {
        if (!isset($cols[$col])) {
            @$db->exec($ddl);
        }
    }

    @$db->exec('CREATE INDEX IF NOT EXISTS idx_fpl_void_date_faction ON faction_point_logs (is_void, date_key, faction_id)');
    @$db->exec('CREATE INDEX IF NOT EXISTS idx_users_active_ql ON users (is_active, ql_level, qle)');
    @$db->exec('CREATE INDEX IF NOT EXISTS idx_users_active_streak ON users (is_active, checkin_streak, last_checkin_date)');
}

function getEffectiveUserCheckinStreak(array $userRow): int {
    $rawStreak = max(0, (int)($userRow['checkin_streak'] ?? 0));
    if ($rawStreak <= 0) {
        return 0;
    }
    $lastDate = trim((string)($userRow['last_checkin_date'] ?? ''));
    if ($lastDate === '') {
        return 0;
    }
    $tzName = trim((string)($userRow['ql_timezone'] ?? ''));
    if ($tzName === '') {
        $tzName = 'Asia/Jakarta';
    }
    try {
        $tz = new DateTimeZone($tzName);
    } catch (Throwable $e) {
        $tz = new DateTimeZone('Asia/Jakarta');
    }
    $now = new DateTimeImmutable('now', $tz);
    $today = $now->format('Y-m-d');
    $yesterday = $now->modify('-1 day')->format('Y-m-d');
    return ($lastDate === $today || $lastDate === $yesterday) ? $rawStreak : 0;
}

function getGlobalUserLeaderboard(SQLite3 $db, string $board = 'ql', int $limit = 30): array {
    ensureLeaderboardSchema($db);
    $limit = max(1, min(100, $limit));

    if ($board === 'streak') {
        $stmt = $db->prepare('
            SELECT u.id, u.username, COALESCE(u.role, "user") AS role,
                   COALESCE(u.avatar_url, "") AS avatar_url,
                   COALESCE(u.ql_level, 1) AS ql_level,
                   COALESCE(u.qle, 0) AS qle,
                   COALESCE(u.checkin_streak, 0) AS checkin_streak,
                   COALESCE(u.last_checkin_date, "") AS last_checkin_date,
                   COALESCE(u.ql_timezone, "Asia/Jakarta") AS ql_timezone,
                   pf.id AS faction_id,
                   pf.name AS faction_name,
                   pf.short_code AS faction_short_code,
                   pf.accent_color AS faction_accent_color,
                   pf.emblem_key AS faction_emblem_key,
                   pf.slug AS faction_slug
            FROM users u
            LEFT JOIN faction_members fm ON fm.user_id = u.id AND fm.is_primary = 1
            LEFT JOIN factions pf ON pf.id = fm.faction_id AND pf.is_active = 1
            WHERE COALESCE(u.is_active, 1) = 1 AND COALESCE(u.is_permanent_ban, 0) = 0
            ORDER BY COALESCE(u.checkin_streak, 0) DESC, COALESCE(u.qle, 0) DESC, u.id ASC
            LIMIT 300
        ');
        $res = $stmt->execute();
        $rows = [];
        while ($res && ($row = $res->fetchArray(SQLITE3_ASSOC))) {
            $row['effective_streak'] = getEffectiveUserCheckinStreak($row);
            $row['recorded_streak'] = (int)$row['checkin_streak'];
            $rows[] = $row;
        }
        usort($rows, static function (array $a, array $b): int {
            $cmp = (int)$b['effective_streak'] <=> (int)$a['effective_streak'];
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmpRaw = (int)$b['recorded_streak'] <=> (int)$a['recorded_streak'];
            if ($cmpRaw !== 0) {
                return $cmpRaw;
            }
            $cmpQle = (int)$b['qle'] <=> (int)$a['qle'];
            if ($cmpQle !== 0) {
                return $cmpQle;
            }
            return (int)$a['id'] <=> (int)$b['id'];
        });
        return array_slice($rows, 0, $limit);
    }

    if ($board === 'qle') {
        $stmt = $db->prepare('
            SELECT u.id, u.username, COALESCE(u.role, "user") AS role,
                   COALESCE(u.avatar_url, "") AS avatar_url,
                   COALESCE(u.ql_level, 1) AS ql_level,
                   COALESCE(u.qle, 0) AS qle,
                   COALESCE(u.checkin_streak, 0) AS checkin_streak,
                   COALESCE(u.last_checkin_date, "") AS last_checkin_date,
                   COALESCE(u.ql_timezone, "Asia/Jakarta") AS ql_timezone,
                   pf.id AS faction_id,
                   pf.name AS faction_name,
                   pf.short_code AS faction_short_code,
                   pf.accent_color AS faction_accent_color,
                   pf.emblem_key AS faction_emblem_key,
                   pf.slug AS faction_slug
            FROM users u
            LEFT JOIN faction_members fm ON fm.user_id = u.id AND fm.is_primary = 1
            LEFT JOIN factions pf ON pf.id = fm.faction_id AND pf.is_active = 1
            WHERE COALESCE(u.is_active, 1) = 1 AND COALESCE(u.is_permanent_ban, 0) = 0
            ORDER BY COALESCE(u.qle, 0) DESC, COALESCE(u.ql_level, 1) DESC, u.id ASC
            LIMIT :lim
        ');
    } else {
        $stmt = $db->prepare('
            SELECT u.id, u.username, COALESCE(u.role, "user") AS role,
                   COALESCE(u.avatar_url, "") AS avatar_url,
                   COALESCE(u.ql_level, 1) AS ql_level,
                   COALESCE(u.qle, 0) AS qle,
                   COALESCE(u.checkin_streak, 0) AS checkin_streak,
                   COALESCE(u.last_checkin_date, "") AS last_checkin_date,
                   COALESCE(u.ql_timezone, "Asia/Jakarta") AS ql_timezone,
                   pf.id AS faction_id,
                   pf.name AS faction_name,
                   pf.short_code AS faction_short_code,
                   pf.accent_color AS faction_accent_color,
                   pf.emblem_key AS faction_emblem_key,
                   pf.slug AS faction_slug
            FROM users u
            LEFT JOIN faction_members fm ON fm.user_id = u.id AND fm.is_primary = 1
            LEFT JOIN factions pf ON pf.id = fm.faction_id AND pf.is_active = 1
            WHERE COALESCE(u.is_active, 1) = 1 AND COALESCE(u.is_permanent_ban, 0) = 0
            ORDER BY COALESCE(u.ql_level, 1) DESC, COALESCE(u.qle, 0) DESC, u.id ASC
            LIMIT :lim
        ');
    }

    $stmt->bindValue(':lim', $limit, SQLITE3_INTEGER);
    $res = $stmt->execute();
    $rows = [];
    while ($res && ($row = $res->fetchArray(SQLITE3_ASSOC))) {
        $row['effective_streak'] = getEffectiveUserCheckinStreak($row);
        $rows[] = $row;
    }
    return $rows;
}

function getUserRankOnGlobalBoard(SQLite3 $db, int $userId, string $board = 'ql'): ?array {
    if ($userId <= 0) {
        return null;
    }
    $rows = getGlobalUserLeaderboard($db, $board, 100);
    foreach ($rows as $idx => $r) {
        if ((int)$r['id'] === $userId) {
            return ['rank' => $idx + 1, 'row' => $r, 'in_top_100' => true];
        }
    }

    $uStmt = $db->prepare('
        SELECT id, username,
               COALESCE(ql_level, 1) AS ql_level,
               COALESCE(qle, 0) AS qle,
               COALESCE(checkin_streak, 0) AS checkin_streak,
               COALESCE(last_checkin_date, "") AS last_checkin_date,
               COALESCE(ql_timezone, "Asia/Jakarta") AS ql_timezone
        FROM users
        WHERE id = :uid AND COALESCE(is_active, 1) = 1 AND COALESCE(is_permanent_ban, 0) = 0
        LIMIT 1
    ');
    $uStmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $me = $uStmt->execute()->fetchArray(SQLITE3_ASSOC);
    if (!$me) {
        return null;
    }
    $me['effective_streak'] = getEffectiveUserCheckinStreak($me);

    if ($board === 'qle') {
        $cStmt = $db->prepare('
            SELECT COUNT(*) FROM users
            WHERE COALESCE(is_active, 1) = 1 AND COALESCE(is_permanent_ban, 0) = 0
              AND (COALESCE(qle, 0) > :qle OR (COALESCE(qle, 0) = :qle AND (COALESCE(ql_level, 1) > :ql OR (COALESCE(ql_level, 1) = :ql AND id < :uid))))
        ');
        $cStmt->bindValue(':qle', (int)$me['qle'], SQLITE3_INTEGER);
        $cStmt->bindValue(':ql', (int)$me['ql_level'], SQLITE3_INTEGER);
        $cStmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
        $rank = (int)$cStmt->execute()->fetchArray(SQLITE3_NUM)[0] + 1;
        return ['rank' => $rank, 'row' => $me, 'in_top_100' => false];
    }

    if ($board === 'ql') {
        $cStmt = $db->prepare('
            SELECT COUNT(*) FROM users
            WHERE COALESCE(is_active, 1) = 1 AND COALESCE(is_permanent_ban, 0) = 0
              AND (COALESCE(ql_level, 1) > :ql OR (COALESCE(ql_level, 1) = :ql AND (COALESCE(qle, 0) > :qle OR (COALESCE(qle, 0) = :qle AND id < :uid))))
        ');
        $cStmt->bindValue(':ql', (int)$me['ql_level'], SQLITE3_INTEGER);
        $cStmt->bindValue(':qle', (int)$me['qle'], SQLITE3_INTEGER);
        $cStmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
        $rank = (int)$cStmt->execute()->fetchArray(SQLITE3_NUM)[0] + 1;
        return ['rank' => $rank, 'row' => $me, 'in_top_100' => false];
    }

    return ['rank' => null, 'row' => $me, 'in_top_100' => false];
}

function getLeaderboardAvailableFcpYears(SQLite3 $db): array {
    ensureLeaderboardSchema($db);
    $tz = new DateTimeZone('Asia/Jakarta');
    $currentYear = max(2026, (int)(new DateTimeImmutable('now', $tz))->format('Y'));
    $years = [];
    for ($y = 2026; $y <= $currentYear; $y++) {
        $years[$y] = true;
    }

    $res = @$db->query("SELECT DISTINCT CAST(substr(date_key, 1, 4) AS INTEGER) AS yr FROM faction_point_logs WHERE is_void = 0 AND length(date_key) >= 4 AND CAST(substr(date_key, 1, 4) AS INTEGER) >= 2026 ORDER BY yr DESC");
    while ($res && ($row = $res->fetchArray(SQLITE3_NUM))) {
        $y = (int)$row[0];
        if ($y >= 2026) {
            $years[$y] = true;
        }
    }

    $list = array_keys($years);
    rsort($list);
    return $list;
}

function getYearlyFcpLeaderboard(SQLite3 $db, int $year = 2026, int $limit = 30): array {
    ensureLeaderboardSchema($db);
    $year = max(2026, $year);
    $yearStr = (string)$year;
    $limit = max(1, min(100, $limit));

    $stmt = $db->prepare('
        SELECT f.*,
               COALESCE(ys.yearly_fcp, 0) AS yearly_fcp,
               COALESCE(ys.contributors, 0) AS contributors,
               COALESCE(ys.active_days, 0) AS active_days,
               COALESCE(ys.log_entries, 0) AS log_entries,
               (SELECT COUNT(*) FROM faction_members fm WHERE fm.faction_id = f.id) AS member_count
        FROM factions f
        LEFT JOIN (
            SELECT faction_id,
                   COALESCE(SUM(delta_fcp), 0) AS yearly_fcp,
                   COUNT(DISTINCT user_id) AS contributors,
                   COUNT(DISTINCT date_key) AS active_days,
                   COUNT(*) AS log_entries
            FROM faction_point_logs
            WHERE is_void = 0 AND substr(date_key, 1, 4) = :yr
            GROUP BY faction_id
        ) ys ON ys.faction_id = f.id
        WHERE f.is_active = 1
        ORDER BY yearly_fcp DESC, contributors DESC, member_count DESC, f.id ASC
        LIMIT :lim
    ');
    $stmt->bindValue(':yr', $yearStr, SQLITE3_TEXT);
    $stmt->bindValue(':lim', $limit, SQLITE3_INTEGER);
    $res = $stmt->execute();

    $rows = [];
    while ($res && ($row = $res->fetchArray(SQLITE3_ASSOC))) {
        $mc = (int)$row['member_count'];
        $row['size_tier'] = $mc > 1000 ? 'Mega' : ($mc > 250 ? 'Guild' : 'Squad');
        $rows[] = $row;
    }
    return $rows;
}

function getYearlyFcpLogs(SQLite3 $db, int $year = 2026, int $limit = 40, int $factionId = 0): array {
    ensureLeaderboardSchema($db);
    $year = max(2026, $year);
    $yearStr = (string)$year;
    $limit = max(1, min(100, $limit));

    if ($factionId > 0) {
        $stmt = $db->prepare('
            SELECT fpl.id, fpl.faction_id, fpl.user_id, fpl.period_key, fpl.date_key,
                   fpl.source, fpl.delta_fcp, fpl.note, fpl.created_at,
                   f.name AS faction_name, f.slug AS faction_slug, f.short_code, f.accent_color, f.emblem_key,
                   u.username, COALESCE(u.role, "user") AS role, COALESCE(u.ql_level, 1) AS ql_level
            FROM faction_point_logs fpl
            JOIN factions f ON f.id = fpl.faction_id AND f.is_active = 1
            JOIN users u ON u.id = fpl.user_id
            WHERE fpl.is_void = 0
              AND substr(fpl.date_key, 1, 4) = :yr
              AND CAST(substr(fpl.date_key, 1, 4) AS INTEGER) >= 2026
              AND fpl.faction_id = :fid
            ORDER BY fpl.date_key DESC, fpl.id DESC
            LIMIT :lim
        ');
        $stmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    } else {
        $stmt = $db->prepare('
            SELECT fpl.id, fpl.faction_id, fpl.user_id, fpl.period_key, fpl.date_key,
                   fpl.source, fpl.delta_fcp, fpl.note, fpl.created_at,
                   f.name AS faction_name, f.slug AS faction_slug, f.short_code, f.accent_color, f.emblem_key,
                   u.username, COALESCE(u.role, "user") AS role, COALESCE(u.ql_level, 1) AS ql_level
            FROM faction_point_logs fpl
            JOIN factions f ON f.id = fpl.faction_id AND f.is_active = 1
            JOIN users u ON u.id = fpl.user_id
            WHERE fpl.is_void = 0
              AND substr(fpl.date_key, 1, 4) = :yr
              AND CAST(substr(fpl.date_key, 1, 4) AS INTEGER) >= 2026
            ORDER BY fpl.date_key DESC, fpl.id DESC
            LIMIT :lim
        ');
    }

    $stmt->bindValue(':yr', $yearStr, SQLITE3_TEXT);
    $stmt->bindValue(':lim', $limit, SQLITE3_INTEGER);
    $res = $stmt->execute();

    $rows = [];
    while ($res && ($row = $res->fetchArray(SQLITE3_ASSOC))) {
        $rows[] = $row;
    }
    return $rows;
}

function renderLeaderboardFactionPill(array $row, string $rootPath = ''): string {
    $code = trim((string)($row['faction_short_code'] ?? ''));
    $slug = trim((string)($row['faction_slug'] ?? ''));
    if ($code === '' || $slug === '') {
        return '';
    }
    $color = function_exists('sanitizeSolidHexColor')
        ? sanitizeSolidHexColor((string)($row['faction_accent_color'] ?? '#2563eb'), '#2563eb')
        : '#2563eb';
    $emblem = function_exists('getFactionEmblemSvg')
        ? getFactionEmblemSvg((string)($row['faction_emblem_key'] ?? 'shield'), $color, 12)
        : '';
    $title = htmlspecialchars((string)($row['faction_name'] ?? $code), ENT_QUOTES, 'UTF-8');
    return '<a href="' . $rootPath . 'factions/' . urlencode($slug) . '" class="pq-faction-tag" title="' . $title . '" style="display:inline-flex;align-items:center;gap:3px;padding:1px 6px;border-radius:999px;border:1px solid ' . $color . ';background:#ffffff;color:' . $color . ';font-size:.68rem;font-weight:700;text-decoration:none;line-height:1.2;">' . $emblem . '<span>' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '</span></a>';
}

function getYearlyFcpSummaryMeta(SQLite3 $db, int $year = 2026): array {
    ensureLeaderboardSchema($db);
    $year = max(2026, $year);
    $stmt = $db->prepare('
        SELECT COALESCE(SUM(delta_fcp), 0) AS total_fcp,
               COUNT(*) AS total_logs,
               COUNT(DISTINCT faction_id) AS active_factions,
               COUNT(DISTINCT user_id) AS active_users
        FROM faction_point_logs
        WHERE is_void = 0
          AND substr(date_key, 1, 4) = :yr
          AND CAST(substr(date_key, 1, 4) AS INTEGER) >= 2026
    ');
    $stmt->bindValue(':yr', (string)$year, SQLITE3_TEXT);
    $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC) ?: [];
    return [
        'year' => $year,
        'total_fcp' => (int)($row['total_fcp'] ?? 0),
        'total_logs' => (int)($row['total_logs'] ?? 0),
        'active_factions' => (int)($row['active_factions'] ?? 0),
        'active_users' => (int)($row['active_users'] ?? 0),
    ];
}
