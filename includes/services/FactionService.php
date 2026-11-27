<?php

declare(strict_types=1);

/**
 * FactionService: Hybrid Telegram-Topics + Discord-Roles Factions system,
 * FCP (Faction Contribution Points) ledger, custom roles & granular permissions,
 * varied faction chat, collective quests, and weighted leaderboard.
 */

function getFactionTimezone(): DateTimeZone {
    return new DateTimeZone('Asia/Jakarta');
}

function getFactionPeriodKey(?int $ts = null): string {
    $dt = new DateTimeImmutable('@' . ($ts ?? time()));
    return $dt->setTimezone(getFactionTimezone())->format('o-\WW');
}

function getFactionDateKey(?int $ts = null): string {
    $dt = new DateTimeImmutable('@' . ($ts ?? time()));
    return $dt->setTimezone(getFactionTimezone())->format('Y-m-d');
}

function getFactionWeekWindowInfo(): array {
    $tz = getFactionTimezone();
    $now = new DateTimeImmutable('now', $tz);
    $monday = $now->modify('monday this week')->setTime(0, 0, 0);
    if ($monday > $now) {
        $monday = $now->modify('last monday')->setTime(0, 0, 0);
    }
    $sundayEnd = $monday->modify('+6 days')->setTime(23, 59, 59);
    return [
        'period_key' => $now->format('o-\WW'),
        'date_key' => $now->format('Y-m-d'),
        'weekday' => (int)$now->format('N'),
        'week_start' => $monday->format('Y-m-d H:i'),
        'week_end' => $sundayEnd->format('Y-m-d H:i'),
        'seconds_remaining' => max(0, $sundayEnd->getTimestamp() - $now->getTimestamp()),
    ];
}

function sanitizeSolidHexColor(string $hex, string $fallback = '#2563eb'): string {
    $clean = trim($hex);
    if (preg_match('/^#[0-9a-fA-F]{6}$/', $clean) === 1) {
        return strtolower($clean);
    }
    return $fallback;
}

function getFactionEmblemCatalog(): array {
    return [
        'shield' => 'Shield',
        'flame' => 'Flame',
        'leaf' => 'Leaf',
        'bolt' => 'Bolt',
        'compass' => 'Compass',
        'crown' => 'Crown',
        'star' => 'Star',
        'diamond' => 'Diamond',
    ];
}

function getFactionEmblemSvg(string $key, string $color = '#2563eb', int $size = 18): string {
    $c = sanitizeSolidHexColor($color, '#2563eb');
    $s = max(12, min(48, $size));
    $paths = [
        'shield' => '<path d="M12 2l7 3v6c0 5-3.1 9.4-7 11-3.9-1.6-7-6-7-11V5l7-3z" fill="' . $c . '"/><path d="M9.5 12l1.8 1.8 3.5-3.8" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>',
        'flame' => '<path d="M12 2c2.5 3.4 6 6.2 6 10.6A6 6 0 1 1 6 12.6c0-2.6 1.4-5 3.2-6.8.2 1.8 1.2 2.9 2.3 3.4-.3-2.3.1-4.8.5-7.2z" fill="' . $c . '"/>',
        'leaf' => '<path d="M19 4C11 4 5 9 5 16c0 1.4.4 2.7 1.1 3.8C9.8 19.6 18 16.5 19 4z" fill="' . $c . '"/><path d="M6 19c2.5-3 6-6 10-8" fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round"/>',
        'bolt' => '<path d="M13 2L4.5 13.5H11l-1 8.5 9.5-12H13V2z" fill="' . $c . '"/>',
        'compass' => '<circle cx="12" cy="12" r="9.5" fill="' . $c . '"/><polygon points="15.5,8.5 13.4,13.4 8.5,15.5 10.6,10.6" fill="#fff"/>',
        'crown' => '<path d="M3 18h18v2H3v-2zm0-2l2-9 4.5 4L12 5l2.5 6L19 7l2 9H3z" fill="' . $c . '"/>',
        'star' => '<path d="M12 2.5l2.9 5.9 6.5.9-4.7 4.6 1.1 6.5L12 17.3l-5.8 3.1 1.1-6.5L2.6 9.3l6.5-.9L12 2.5z" fill="' . $c . '"/>',
        'diamond' => '<path d="M12 2l8.5 10L12 22 3.5 12 12 2z" fill="' . $c . '"/>',
    ];
    $inner = $paths[$key] ?? $paths['shield'];
    return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" aria-hidden="true" style="flex-shrink:0;">' . $inner . '</svg>';
}

function getFactionPermissionCatalog(): array {
    return [
        'post_announcement' => 'Kirim Pengumuman (Topic Read-Only)',
        'pin_message' => 'Pin / Unpin Pesan Chat',
        'delete_message' => 'Hapus Pesan Chat Anggota',
        'mute_member' => 'Mute Sementara Anggota di Chat',
        'manage_roles' => 'Buat & Atur Custom Role & Izin',
        'manage_topics' => 'Buat & Atur Topic Chat',
        'manage_quests' => 'Buat Misi Internal Faksi',
        'shoutout_feed' => 'Shoutout Post ke Hub Faksi',
        'kick_member' => 'Keluarkan Anggota dari Faksi',
        'edit_branding' => 'Ubah Branding & Deskripsi Faksi',
    ];
}

function getFactionDailyCapRules(): array {
    return [
        'total' => 100,
        'buckets' => [
            'checkin' => ['cap' => 20, 'sources' => ['checkin']],
            'quest' => ['cap' => 30, 'sources' => ['daily_quest', 'milestone', 'faction_quest']],
            'social' => ['cap' => 50, 'sources' => ['post', 'comment', 'like', 'chat']],
        ],
        'source_points' => [
            'checkin' => 20,
            'daily_quest' => 15,
            'milestone' => 15,
            'faction_quest' => 15,
            'post' => 10,
            'comment' => 5,
            'like' => 2,
            'chat' => 3,
        ],
    ];
}

function ensureFactionSchema(SQLite3 $db): void {
    static $doneMap = [];
    $objId = spl_object_id($db);
    if (isset($doneMap[$objId])) {
        return;
    }
    $doneMap[$objId] = true;

    $db->exec('CREATE TABLE IF NOT EXISTS factions (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        slug TEXT UNIQUE NOT NULL,
        name TEXT NOT NULL,
        short_code TEXT NOT NULL,
        accent_color TEXT DEFAULT "#2563eb",
        emblem_key TEXT DEFAULT "shield",
        banner_url TEXT DEFAULT "",
        description TEXT DEFAULT "",
        owner_id INTEGER NOT NULL DEFAULT 0,
        max_members INTEGER NOT NULL DEFAULT 250,
        is_official INTEGER DEFAULT 0,
        is_active INTEGER DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS faction_roles (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        faction_id INTEGER NOT NULL,
        role_key TEXT NOT NULL,
        name TEXT NOT NULL,
        badge_color TEXT DEFAULT "#64748b",
        icon_key TEXT DEFAULT "shield",
        priority INTEGER NOT NULL DEFAULT 10,
        is_system INTEGER NOT NULL DEFAULT 0,
        permissions_json TEXT DEFAULT "{}",
        created_by INTEGER NOT NULL DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE(faction_id, role_key)
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS faction_members (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        faction_id INTEGER NOT NULL,
        user_id INTEGER NOT NULL,
        role_id INTEGER NOT NULL,
        is_primary INTEGER NOT NULL DEFAULT 0,
        locked_until_week TEXT DEFAULT "",
        muted_until DATETIME DEFAULT NULL,
        joined_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE(faction_id, user_id)
    )');
    $db->exec('CREATE INDEX IF NOT EXISTS idx_faction_members_user_primary ON faction_members (user_id, is_primary)');
    $db->exec('CREATE INDEX IF NOT EXISTS idx_faction_members_faction_role ON faction_members (faction_id, role_id)');

    $db->exec('CREATE TABLE IF NOT EXISTS faction_topics (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        faction_id INTEGER NOT NULL,
        slug TEXT NOT NULL,
        title TEXT NOT NULL,
        description TEXT DEFAULT "",
        topic_type TEXT DEFAULT "general",
        is_readonly INTEGER NOT NULL DEFAULT 0,
        slow_mode_sec INTEGER NOT NULL DEFAULT 0,
        sort_order INTEGER NOT NULL DEFAULT 0,
        created_by INTEGER NOT NULL DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE(faction_id, slug)
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS faction_messages (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        faction_id INTEGER NOT NULL,
        topic_id INTEGER NOT NULL,
        user_id INTEGER NOT NULL,
        reply_to_id INTEGER DEFAULT NULL,
        message TEXT DEFAULT "",
        image_url TEXT DEFAULT "",
        sticker_path TEXT DEFAULT "",
        is_pinned INTEGER NOT NULL DEFAULT 0,
        pinned_by INTEGER DEFAULT NULL,
        is_deleted INTEGER NOT NULL DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )');
    $db->exec('CREATE INDEX IF NOT EXISTS idx_faction_messages_topic ON faction_messages (faction_id, topic_id, id)');

    $db->exec('CREATE TABLE IF NOT EXISTS faction_message_reactions (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        message_id INTEGER NOT NULL,
        user_id INTEGER NOT NULL,
        emoji TEXT NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE(message_id, user_id, emoji)
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS faction_point_logs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        faction_id INTEGER NOT NULL,
        user_id INTEGER NOT NULL,
        period_key TEXT NOT NULL,
        date_key TEXT NOT NULL,
        source TEXT NOT NULL,
        ref_id TEXT DEFAULT "",
        delta_fcp INTEGER NOT NULL,
        note TEXT DEFAULT "",
        is_void INTEGER NOT NULL DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )');
    $db->exec('CREATE INDEX IF NOT EXISTS idx_fpl_user_date ON faction_point_logs (user_id, date_key, is_void)');
    $db->exec('CREATE INDEX IF NOT EXISTS idx_fpl_period_faction ON faction_point_logs (period_key, faction_id, is_void)');

    $db->exec('CREATE TABLE IF NOT EXISTS faction_period_stats (
        period_key TEXT NOT NULL,
        faction_id INTEGER NOT NULL,
        total_fcp INTEGER NOT NULL DEFAULT 0,
        active_members INTEGER NOT NULL DEFAULT 0,
        weighted_score INTEGER NOT NULL DEFAULT 0,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (period_key, faction_id)
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS faction_user_period_stats (
        period_key TEXT NOT NULL,
        faction_id INTEGER NOT NULL,
        user_id INTEGER NOT NULL,
        total_fcp INTEGER NOT NULL DEFAULT 0,
        checkin_days INTEGER NOT NULL DEFAULT 0,
        last_checkin_date TEXT DEFAULT "",
        last_activity_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (period_key, faction_id, user_id)
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS faction_quests (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        faction_id INTEGER NOT NULL,
        period_key TEXT NOT NULL,
        quest_key TEXT NOT NULL,
        title TEXT NOT NULL,
        description TEXT DEFAULT "",
        target_value INTEGER NOT NULL DEFAULT 50,
        current_value INTEGER NOT NULL DEFAULT 0,
        reward_qle INTEGER NOT NULL DEFAULT 40,
        is_custom INTEGER NOT NULL DEFAULT 0,
        created_by INTEGER NOT NULL DEFAULT 0,
        completed_at DATETIME DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE(faction_id, period_key, quest_key)
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS faction_quest_claims (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        faction_id INTEGER NOT NULL,
        user_id INTEGER NOT NULL,
        period_key TEXT NOT NULL,
        quest_key TEXT NOT NULL,
        claimed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE(user_id, period_key, quest_key)
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS faction_seasons (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        period_key TEXT NOT NULL,
        period_type TEXT DEFAULT "weekly",
        winner_faction_id INTEGER DEFAULT NULL,
        summary_json TEXT DEFAULT "{}",
        closed_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )');

    $db->exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_faction_seasons_period ON faction_seasons (period_key, period_type)');

    $db->exec('CREATE TABLE IF NOT EXISTS faction_trophies (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        faction_id INTEGER NOT NULL,
        period_key TEXT NOT NULL,
        rank_pos INTEGER NOT NULL,
        division TEXT DEFAULT "Bronze",
        weighted_score INTEGER DEFAULT 0,
        total_fcp INTEGER DEFAULT 0,
        active_members INTEGER DEFAULT 0,
        title TEXT NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE(faction_id, period_key)
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS faction_feed_shoutouts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        faction_id INTEGER NOT NULL,
        post_id INTEGER NOT NULL,
        user_id INTEGER NOT NULL,
        period_key TEXT NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE(faction_id, post_id)
    )');

    seedOfficialFactionsIfEmpty($db);
    autoSettlePreviousFactionWeek($db);
}

function seedDefaultFactionRolesAndTopics(SQLite3 $db, int $factionId, int $creatorId): array {
    $allPerms = array_fill_keys(array_keys(getFactionPermissionCatalog()), true);
    $officerPerms = [
        'post_announcement' => true,
        'pin_message' => true,
        'delete_message' => true,
        'mute_member' => true,
        'manage_roles' => true,
        'manage_topics' => true,
        'manage_quests' => true,
        'shoutout_feed' => true,
        'kick_member' => true,
        'edit_branding' => false,
    ];
    $memberPerms = array_fill_keys(array_keys(getFactionPermissionCatalog()), false);

    $roles = [
        ['leader', 'Leader', '#1d4ed8', 'crown', 100, 1, $allPerms],
        ['officer', 'Officer', '#0f766e', 'shield', 70, 1, $officerPerms],
        ['member', 'Member', '#475569', 'star', 10, 1, $memberPerms],
    ];
    $roleIds = [];
    $rStmt = $db->prepare('INSERT OR IGNORE INTO faction_roles (faction_id, role_key, name, badge_color, icon_key, priority, is_system, permissions_json, created_by) VALUES (:fid, :rk, :nm, :bc, :ik, :pr, :sys, :pj, :cb)');
    foreach ($roles as $r) {
        $rStmt->reset();
        $rStmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
        $rStmt->bindValue(':rk', $r[0], SQLITE3_TEXT);
        $rStmt->bindValue(':nm', $r[1], SQLITE3_TEXT);
        $rStmt->bindValue(':bc', $r[2], SQLITE3_TEXT);
        $rStmt->bindValue(':ik', $r[3], SQLITE3_TEXT);
        $rStmt->bindValue(':pr', $r[4], SQLITE3_INTEGER);
        $rStmt->bindValue(':sys', $r[5], SQLITE3_INTEGER);
        $rStmt->bindValue(':pj', json_encode($r[6]), SQLITE3_TEXT);
        $rStmt->bindValue(':cb', $creatorId, SQLITE3_INTEGER);
        $rStmt->execute();
    }

    $selRole = $db->prepare('SELECT id, role_key FROM faction_roles WHERE faction_id = :fid');
    $selRole->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $res = $selRole->execute();
    while ($res && ($row = $res->fetchArray(SQLITE3_ASSOC))) {
        $roleIds[(string)$row['role_key']] = (int)$row['id'];
    }

    $topics = [
        ['pengumuman', 'Pengumuman', 'Info resmi dari Leader, Officer, dan Admin', 'announcement', 1, 0, 1],
        ['obrolan', 'Obrolan Umum', 'Diskusi santai sesama anggota faksi', 'general', 0, 0, 2],
        ['misi-fcp', 'Misi & Strategi FCP', 'Koordinasi check-in, quest harian, dan target mingguan', 'quest', 0, 0, 3],
    ];
    $tStmt = $db->prepare('INSERT OR IGNORE INTO faction_topics (faction_id, slug, title, description, topic_type, is_readonly, slow_mode_sec, sort_order, created_by) VALUES (:fid, :sl, :ti, :ds, :tt, :ro, :sm, :so, :cb)');
    foreach ($topics as $t) {
        $tStmt->reset();
        $tStmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
        $tStmt->bindValue(':sl', $t[0], SQLITE3_TEXT);
        $tStmt->bindValue(':ti', $t[1], SQLITE3_TEXT);
        $tStmt->bindValue(':ds', $t[2], SQLITE3_TEXT);
        $tStmt->bindValue(':tt', $t[3], SQLITE3_TEXT);
        $tStmt->bindValue(':ro', $t[4], SQLITE3_INTEGER);
        $tStmt->bindValue(':sm', $t[5], SQLITE3_INTEGER);
        $tStmt->bindValue(':so', $t[6], SQLITE3_INTEGER);
        $tStmt->bindValue(':cb', $creatorId, SQLITE3_INTEGER);
        $tStmt->execute();
    }

    ensureDefaultWeeklyFactionQuests($db, $factionId, getFactionPeriodKey());
    return $roleIds;
}

function ensureDefaultWeeklyFactionQuests(SQLite3 $db, int $factionId, string $periodKey): void {
    $defaults = [
        ['weekly_fcp_500', 'Dorongan FCP Mingguan', 'Kumpulkan total 500 FCP bersama anggota faksi minggu ini.', 500, 60],
        ['weekly_fcp_2000', 'Target Utama Klasemen', 'Kumpulkan total 2.000 FCP untuk mengunci peti QLE kolektif.', 2000, 120],
    ];
    $stmt = $db->prepare('INSERT OR IGNORE INTO faction_quests (faction_id, period_key, quest_key, title, description, target_value, current_value, reward_qle, is_custom, created_by) VALUES (:fid, :pk, :qk, :ti, :ds, :tv, 0, :rq, 0, 0)');
    foreach ($defaults as $q) {
        $stmt->reset();
        $stmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
        $stmt->bindValue(':pk', $periodKey, SQLITE3_TEXT);
        $stmt->bindValue(':qk', $q[0], SQLITE3_TEXT);
        $stmt->bindValue(':ti', $q[1], SQLITE3_TEXT);
        $stmt->bindValue(':ds', $q[2], SQLITE3_TEXT);
        $stmt->bindValue(':tv', $q[3], SQLITE3_INTEGER);
        $stmt->bindValue(':rq', $q[4], SQLITE3_INTEGER);
        $stmt->execute();
    }
}

function seedOfficialFactionsIfEmpty(SQLite3 $db): void {
    $cnt = (int)$db->querySingle('SELECT COUNT(*) FROM factions');
    if ($cnt > 0) {
        return;
    }
    $starters = [
        ['vanguard', 'Vanguard', 'VGD', '#2563eb', 'shield', 'Faksi pelopor strategi cepat, diskusi teknologi, dan solidaritas check-in konsisten.'],
        ['solaris', 'Solaris', 'SLR', '#d97706', 'flame', 'Faksi kreator aktif, diskusi hangat, dan penggerak daily quest komunitas.'],
        ['verdant', 'Verdant', 'VRD', '#059669', 'leaf', 'Faksi kolaboratif pecinta kuliner LamanKita, komunitas santai, dan progres stabil.'],
    ];
    $ins = $db->prepare('INSERT OR IGNORE INTO factions (slug, name, short_code, accent_color, emblem_key, description, owner_id, max_members, is_official, is_active) VALUES (:sl, :nm, :sc, :ac, :ek, :ds, 0, 25000, 1, 1)');
    foreach ($starters as $st) {
        $ins->reset();
        $ins->bindValue(':sl', $st[0], SQLITE3_TEXT);
        $ins->bindValue(':nm', $st[1], SQLITE3_TEXT);
        $ins->bindValue(':sc', $st[2], SQLITE3_TEXT);
        $ins->bindValue(':ac', $st[3], SQLITE3_TEXT);
        $ins->bindValue(':ek', $st[4], SQLITE3_TEXT);
        $ins->bindValue(':ds', $st[5], SQLITE3_TEXT);
        $ins->execute();
        $fid = (int)$db->lastInsertRowID();
        if ($fid > 0) {
            seedDefaultFactionRolesAndTopics($db, $fid, 0);
        }
    }
}

function getFactionBySlug(SQLite3 $db, string $slug): ?array {
    ensureFactionSchema($db);
    $stmt = $db->prepare('SELECT f.*, (SELECT COUNT(*) FROM faction_members fm WHERE fm.faction_id = f.id) AS member_count FROM factions f WHERE f.slug = :sl AND f.is_active = 1 LIMIT 1');
    $stmt->bindValue(':sl', strtolower(trim($slug)), SQLITE3_TEXT);
    $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    return $row ?: null;
}

function getFactionById(SQLite3 $db, int $factionId): ?array {
    ensureFactionSchema($db);
    $stmt = $db->prepare('SELECT f.*, (SELECT COUNT(*) FROM faction_members fm WHERE fm.faction_id = f.id) AS member_count FROM factions f WHERE f.id = :id AND f.is_active = 1 LIMIT 1');
    $stmt->bindValue(':id', $factionId, SQLITE3_INTEGER);
    $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    return $row ?: null;
}

function getUserFactionMembership(SQLite3 $db, int $factionId, int $userId): ?array {
    if ($factionId <= 0 || $userId <= 0) {
        return null;
    }
    ensureFactionSchema($db);
    $stmt = $db->prepare('
        SELECT fm.*, fr.role_key, fr.name AS role_name, fr.badge_color, fr.icon_key, fr.priority, fr.is_system, fr.permissions_json
        FROM faction_members fm
        JOIN faction_roles fr ON fm.role_id = fr.id
        WHERE fm.faction_id = :fid AND fm.user_id = :uid
        LIMIT 1
    ');
    $stmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $stmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    if (!$row) {
        return null;
    }
    $perms = json_decode((string)($row['permissions_json'] ?? '{}'), true);
    $row['permissions'] = is_array($perms) ? $perms : [];
    return $row;
}

function isSiteAdminUser(SQLite3 $db, int $userId): bool {
    if ($userId <= 0) {
        return false;
    }
    $stmt = $db->prepare('SELECT role FROM users WHERE id = :id LIMIT 1');
    $stmt->bindValue(':id', $userId, SQLITE3_INTEGER);
    $row = $stmt->execute()->fetchArray(SQLITE3_NUM);
    $role = strtolower(trim((string)($row[0] ?? '')));
    return in_array($role, ['admin', 'superadmin', 'developer'], true);
}

function factionUserHasPermission(SQLite3 $db, int $factionId, int $userId, string $perm): bool {
    if ($userId <= 0) {
        return false;
    }
    if (isSiteAdminUser($db, $userId)) {
        return true;
    }
    $mem = getUserFactionMembership($db, $factionId, $userId);
    if (!$mem) {
        return false;
    }
    $faction = getFactionById($db, $factionId);
    if ($faction && (int)$faction['owner_id'] === $userId) {
        return true;
    }
    return !empty($mem['permissions'][$perm]);
}

function getUserPrimaryFaction(SQLite3 $db, int $userId): ?array {
    if ($userId <= 0) {
        return null;
    }
    ensureFactionSchema($db);
    $stmt = $db->prepare('
        SELECT f.*, fm.is_primary, fm.locked_until_week, fr.name AS role_name, fr.badge_color, fr.role_key
        FROM faction_members fm
        JOIN factions f ON fm.faction_id = f.id
        JOIN faction_roles fr ON fm.role_id = fr.id
        WHERE fm.user_id = :uid AND fm.is_primary = 1 AND f.is_active = 1
        LIMIT 1
    ');
    $stmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    return $row ?: null;
}

function getUserJoinedFactions(SQLite3 $db, int $userId): array {
    if ($userId <= 0) {
        return [];
    }
    ensureFactionSchema($db);
    $stmt = $db->prepare('
        SELECT f.*, fm.is_primary, fm.locked_until_week, fr.name AS role_name, fr.badge_color, fr.role_key,
               (SELECT COUNT(*) FROM faction_members fm2 WHERE fm2.faction_id = f.id) AS member_count
        FROM faction_members fm
        JOIN factions f ON fm.faction_id = f.id
        JOIN faction_roles fr ON fm.role_id = fr.id
        WHERE fm.user_id = :uid AND f.is_active = 1
        ORDER BY fm.is_primary DESC, fm.joined_at ASC
    ');
    $stmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $res = $stmt->execute();
    $out = [];
    while ($res && ($row = $res->fetchArray(SQLITE3_ASSOC))) {
        $out[] = $row;
    }
    return $out;
}

function getUserFactionCreateEligibility(SQLite3 $db, int $userId, ?string $todayOverride = null): array {
    if ($userId <= 0) {
        return [
            'eligible' => false,
            'tier' => 'free',
            'reason' => 'Login diperlukan.',
            'age_ok' => false,
            'ql_ok' => false,
            'ql_level' => 1,
            'min_ql_level' => 5,
            'joined_label' => '-',
            'unlock_date' => '',
            'unlock_label' => '-',
        ];
    }

    $perks = getUserTierPerks($db, $userId);
    $tier = (string)($perks['tier'] ?? 'free');
    $isAdmin = isSiteAdminUser($db, $userId);

    $colsRes = $db->query('PRAGMA table_info(users)');
    $hasCreatedAt = false;
    while ($colsRes && ($c = $colsRes->fetchArray(SQLITE3_ASSOC))) {
        if (($c['name'] ?? '') === 'created_at') {
            $hasCreatedAt = true;
            break;
        }
    }

    $selectSql = $hasCreatedAt
        ? 'SELECT COALESCE(ql_level, 1) AS ql_level, created_at FROM users WHERE id = :uid LIMIT 1'
        : 'SELECT COALESCE(ql_level, 1) AS ql_level, "" AS created_at FROM users WHERE id = :uid LIMIT 1';
    $uStmt = $db->prepare($selectSql);
    $uStmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $uRow = $uStmt->execute()->fetchArray(SQLITE3_ASSOC) ?: ['ql_level' => 1, 'created_at' => ''];

    $qlLevel = max(1, (int)($uRow['ql_level'] ?? 1));
    $minQl = 5;

    // Basic, Medium, Super, and Admin/Superadmin bypass the Free anti-tuyul waiting period & QL level gate
    if ($isAdmin || $tier !== 'free') {
        return [
            'eligible' => true,
            'tier' => $tier,
            'reason' => '',
            'age_ok' => true,
            'ql_ok' => true,
            'ql_level' => $qlLevel,
            'min_ql_level' => $minQl,
            'joined_label' => '',
            'unlock_date' => '',
            'unlock_label' => '',
        ];
    }

    $tz = new DateTimeZone(date_default_timezone_get() ?: 'UTC');
    $rawCreated = trim((string)($uRow['created_at'] ?? ''));
    $joinTs = $rawCreated !== '' ? strtotime($rawCreated) : false;
    $joinDt = $joinTs !== false
        ? (new DateTimeImmutable('@' . $joinTs))->setTimezone($tz)
        : new DateTimeImmutable('now', $tz);

    $year = (int)$joinDt->format('Y');
    $month = (int)$joinDt->format('n') + 1;
    $day = (int)$joinDt->format('j');
    if ($month > 12) {
        $month = 1;
        $year++;
    }
    $daysInTargetMonth = (int)(new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), $tz))->format('t');
    $targetDay = min($day, $daysInTargetMonth);
    $unlockDt = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $targetDay), $tz);
    $unlockDate = $unlockDt->format('Y-m-d');
    $todayDate = ($todayOverride !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $todayOverride) === 1)
        ? $todayOverride
        : (new DateTimeImmutable('now', $tz))->format('Y-m-d');

    $ageOk = ($todayDate >= $unlockDate);
    $qlOk = ($qlLevel >= $minQl);
    $eligible = $ageOk && $qlOk;

    $joinedLabel = $joinDt->format('d M Y');
    $unlockLabel = $unlockDt->format('d M Y');
    $missing = [];
    if (!$ageOk) {
        $missing[] = "akun minimal berusia 1 bulan sejak bergabung ({$joinedLabel}, terbuka mulai {$unlockLabel})";
    }
    if (!$qlOk) {
        $missing[] = "QL minimal Level {$minQl} (saat ini Lv. {$qlLevel})";
    }
    $reason = $eligible
        ? ''
        : 'Akun Free wajib ' . implode(' dan ', $missing) . ' untuk membuat faksi. Upgrade Basic/Medium/Super untuk langsung membuat faksi tanpa syarat.';

    return [
        'eligible' => $eligible,
        'tier' => $tier,
        'reason' => $reason,
        'age_ok' => $ageOk,
        'ql_ok' => $qlOk,
        'ql_level' => $qlLevel,
        'min_ql_level' => $minQl,
        'joined_label' => $joinedLabel,
        'unlock_date' => $unlockDate,
        'unlock_label' => $unlockLabel,
    ];
}

function createFaction(SQLite3 $db, int $userId, array $input): array {
    ensureFactionSchema($db);
    if ($userId <= 0) {
        return ['success' => false, 'error' => 'Login diperlukan.'];
    }
    $elig = getUserFactionCreateEligibility($db, $userId);
    if (!$elig['eligible']) {
        return ['success' => false, 'http' => 403, 'error' => $elig['reason']];
    }
    $perks = getUserTierPerks($db, $userId);
    $createLimit = (int)($perks['faction_create_limit'] ?? 1);
    $maxMembers = (int)($perks['faction_max_members'] ?? 250);

    $ownStmt = $db->prepare('SELECT COUNT(*) FROM factions WHERE owner_id = :uid AND is_active = 1');
    $ownStmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $ownCount = (int)$ownStmt->execute()->fetchArray(SQLITE3_NUM)[0];
    if (!isSiteAdminUser($db, $userId) && $ownCount >= $createLimit) {
        return ['success' => false, 'error' => "Batas pembuatan faksi untuk paket kamu adalah {$createLimit} faksi."];
    }

    $name = trim((string)($input['name'] ?? ''));
    $shortCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($input['short_code'] ?? '')) ?? '');
    $desc = trim((string)($input['description'] ?? ''));
    $color = sanitizeSolidHexColor((string)($input['accent_color'] ?? '#2563eb'), '#2563eb');
    $emblem = trim((string)($input['emblem_key'] ?? 'shield'));
    $catalog = getFactionEmblemCatalog();
    if (!isset($catalog[$emblem])) {
        $emblem = 'shield';
    }

    if (mb_strlen($name, 'UTF-8') < 3 || mb_strlen($name, 'UTF-8') > 36) {
        return ['success' => false, 'error' => 'Nama faksi harus 3–36 karakter.'];
    }
    if (strlen($shortCode) < 2 || strlen($shortCode) > 4) {
        return ['success' => false, 'error' => 'Kode singkat faksi harus 2–4 huruf/angka.'];
    }
    if (mb_strlen($desc, 'UTF-8') > 300) {
        $desc = mb_substr($desc, 0, 300, 'UTF-8');
    }

    $baseSlug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($name)) ?? '', '-');
    if ($baseSlug === '') {
        $baseSlug = 'faction-' . random_int(100, 999);
    }
    $slug = $baseSlug;
    $chkSlug = $db->prepare('SELECT 1 FROM factions WHERE slug = :sl LIMIT 1');
    for ($i = 0; $i < 8; $i++) {
        $chkSlug->reset();
        $chkSlug->bindValue(':sl', $slug, SQLITE3_TEXT);
        if (!$chkSlug->execute()->fetchArray(SQLITE3_NUM)) {
            break;
        }
        $slug = $baseSlug . '-' . random_int(10, 999);
    }

    $ins = $db->prepare('INSERT INTO factions (slug, name, short_code, accent_color, emblem_key, description, owner_id, max_members, is_official, is_active) VALUES (:sl, :nm, :sc, :ac, :ek, :ds, :oid, :mm, 0, 1)');
    $ins->bindValue(':sl', $slug, SQLITE3_TEXT);
    $ins->bindValue(':nm', $name, SQLITE3_TEXT);
    $ins->bindValue(':sc', $shortCode, SQLITE3_TEXT);
    $ins->bindValue(':ac', $color, SQLITE3_TEXT);
    $ins->bindValue(':ek', $emblem, SQLITE3_TEXT);
    $ins->bindValue(':ds', $desc, SQLITE3_TEXT);
    $ins->bindValue(':oid', $userId, SQLITE3_INTEGER);
    $ins->bindValue(':mm', $maxMembers, SQLITE3_INTEGER);
    $ins->execute();
    $factionId = (int)$db->lastInsertRowID();

    $roleIds = seedDefaultFactionRolesAndTopics($db, $factionId, $userId);
    $leaderRoleId = (int)($roleIds['leader'] ?? 0);
    $hasPrimary = getUserPrimaryFaction($db, $userId) !== null;
    $isPrimary = $hasPrimary ? 0 : 1;
    $lockWeek = $isPrimary ? getFactionPeriodKey() : '';

    $mStmt = $db->prepare('INSERT INTO faction_members (faction_id, user_id, role_id, is_primary, locked_until_week) VALUES (:fid, :uid, :rid, :prim, :lw)');
    $mStmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $mStmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $mStmt->bindValue(':rid', $leaderRoleId, SQLITE3_INTEGER);
    $mStmt->bindValue(':prim', $isPrimary, SQLITE3_INTEGER);
    $mStmt->bindValue(':lw', $lockWeek, SQLITE3_TEXT);
    $mStmt->execute();

    return ['success' => true, 'faction_id' => $factionId, 'slug' => $slug];
}

function joinFaction(SQLite3 $db, int $factionId, int $userId, bool $makePrimary = false): array {
    ensureFactionSchema($db);
    if ($userId <= 0) {
        return ['success' => false, 'error' => 'Login diperlukan.'];
    }
    $faction = getFactionById($db, $factionId);
    if (!$faction) {
        return ['success' => false, 'error' => 'Faksi tidak ditemukan.'];
    }
    $existing = getUserFactionMembership($db, $factionId, $userId);
    if ($existing) {
        if ($makePrimary && (int)$existing['is_primary'] !== 1) {
            return setPrimaryFaction($db, $factionId, $userId);
        }
        return ['success' => true, 'already_member' => true];
    }

    $perks = getUserTierPerks($db, $userId);
    $joinLimit = (int)($perks['faction_join_limit'] ?? 3);
    $joined = getUserJoinedFactions($db, $userId);
    if (!isSiteAdminUser($db, $userId) && count($joined) >= $joinLimit) {
        return ['success' => false, 'error' => "Batas gabung faksi untuk paket kamu adalah {$joinLimit} faksi."];
    }
    if ((int)$faction['member_count'] >= (int)$faction['max_members']) {
        return ['success' => false, 'error' => 'Kapasitas anggota faksi ini sudah penuh.'];
    }

    $rStmt = $db->prepare("SELECT id FROM faction_roles WHERE faction_id = :fid AND role_key = 'member' LIMIT 1");
    $rStmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $rRow = $rStmt->execute()->fetchArray(SQLITE3_NUM);
    $memberRoleId = $rRow ? (int)$rRow[0] : 0;
    if ($memberRoleId <= 0) {
        $seeded = seedDefaultFactionRolesAndTopics($db, $factionId, (int)$faction['owner_id']);
        $memberRoleId = (int)($seeded['member'] ?? 0);
    }

    $currentPrimary = getUserPrimaryFaction($db, $userId);
    $isPrimary = ($currentPrimary === null) ? 1 : 0;
    $periodKey = getFactionPeriodKey();

    $ins = $db->prepare('INSERT INTO faction_members (faction_id, user_id, role_id, is_primary, locked_until_week) VALUES (:fid, :uid, :rid, :prim, :lw)');
    $ins->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $ins->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $ins->bindValue(':rid', $memberRoleId, SQLITE3_INTEGER);
    $ins->bindValue(':prim', $isPrimary, SQLITE3_INTEGER);
    $ins->bindValue(':lw', $isPrimary ? $periodKey : '', SQLITE3_TEXT);
    $ins->execute();

    if ($makePrimary && $currentPrimary !== null) {
        return setPrimaryFaction($db, $factionId, $userId);
    }
    return ['success' => true, 'is_primary' => $isPrimary];
}

function setPrimaryFaction(SQLite3 $db, int $factionId, int $userId): array {
    ensureFactionSchema($db);
    $mem = getUserFactionMembership($db, $factionId, $userId);
    if (!$mem) {
        return ['success' => false, 'error' => 'Gabung ke faksi ini terlebih dahulu.'];
    }
    if ((int)$mem['is_primary'] === 1) {
        return ['success' => true];
    }

    $periodKey = getFactionPeriodKey();
    $currentPrimary = getUserPrimaryFaction($db, $userId);
    if ($currentPrimary !== null && !isSiteAdminUser($db, $userId)) {
        $lockedUntil = (string)($currentPrimary['locked_until_week'] ?? '');
        if ($lockedUntil === $periodKey) {
            // Allow switch ONLY on Monday (weekday 1) if user hasn't earned FCP in the current week yet
            $uFcpStmt = $db->prepare('SELECT COALESCE(SUM(delta_fcp), 0) FROM faction_point_logs WHERE user_id = :uid AND period_key = :pk AND is_void = 0');
            $uFcpStmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
            $uFcpStmt->bindValue(':pk', $periodKey, SQLITE3_TEXT);
            $weekFcp = (int)$uFcpStmt->execute()->fetchArray(SQLITE3_NUM)[0];
            $weekday = (int)(new DateTimeImmutable('now', getFactionTimezone()))->format('N');
            if ($weekday !== 1 || $weekFcp > 0) {
                return ['success' => false, 'error' => "Faksi utama dikunci hingga akhir minggu ({$periodKey}). Pindah faksi hanya dibuka awal minggu sebelum ada kontribusi FCP."];
            }
        }
    }

    $clr = $db->prepare('UPDATE faction_members SET is_primary = 0 WHERE user_id = :uid');
    $clr->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $clr->execute();

    $set = $db->prepare('UPDATE faction_members SET is_primary = 1, locked_until_week = :lw WHERE faction_id = :fid AND user_id = :uid');
    $set->bindValue(':lw', $periodKey, SQLITE3_TEXT);
    $set->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $set->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $set->execute();

    return ['success' => true];
}

function leaveFaction(SQLite3 $db, int $factionId, int $userId): array {
    ensureFactionSchema($db);
    $faction = getFactionById($db, $factionId);
    if (!$faction) {
        return ['success' => false, 'error' => 'Faksi tidak ditemukan.'];
    }
    if ((int)$faction['owner_id'] === $userId) {
        return ['success' => false, 'error' => 'Pemilik faksi tidak dapat keluar langsung (kelola kepemilikan di pengaturan faksi).'];
    }
    $mem = getUserFactionMembership($db, $factionId, $userId);
    if (!$mem) {
        return ['success' => false, 'error' => 'Kamu bukan anggota faksi ini.'];
    }
    if ((int)$mem['is_primary'] === 1 && !isSiteAdminUser($db, $userId)) {
        $periodKey = getFactionPeriodKey();
        $uFcpStmt = $db->prepare('SELECT COALESCE(SUM(delta_fcp), 0) FROM faction_point_logs WHERE user_id = :uid AND period_key = :pk AND is_void = 0');
        $uFcpStmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
        $uFcpStmt->bindValue(':pk', $periodKey, SQLITE3_TEXT);
        $weekFcp = (int)$uFcpStmt->execute()->fetchArray(SQLITE3_NUM)[0];
        if ((string)$mem['locked_until_week'] === $periodKey && $weekFcp > 0) {
            return ['success' => false, 'error' => 'Faksi utama sedang terkunci untuk periode kompetisi minggu ini.'];
        }
    }

    $del = $db->prepare('DELETE FROM faction_members WHERE faction_id = :fid AND user_id = :uid');
    $del->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $del->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $del->execute();

    return ['success' => true];
}

function getFactionRoles(SQLite3 $db, int $factionId): array {
    ensureFactionSchema($db);
    $stmt = $db->prepare('SELECT * FROM faction_roles WHERE faction_id = :fid ORDER BY priority DESC, id ASC');
    $stmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $res = $stmt->execute();
    $roles = [];
    while ($res && ($row = $res->fetchArray(SQLITE3_ASSOC))) {
        $perms = json_decode((string)($row['permissions_json'] ?? '{}'), true);
        $row['permissions'] = is_array($perms) ? $perms : [];
        $roles[] = $row;
    }
    return $roles;
}

function saveFactionCustomRole(SQLite3 $db, int $factionId, int $actorId, array $input): array {
    ensureFactionSchema($db);
    if (!factionUserHasPermission($db, $factionId, $actorId, 'manage_roles')) {
        return ['success' => false, 'error' => 'Kamu tidak memiliki izin mengelola role di faksi ini.'];
    }

    $roleId = (int)($input['role_id'] ?? 0);
    $name = trim((string)($input['name'] ?? ''));
    $badgeColor = sanitizeSolidHexColor((string)($input['badge_color'] ?? '#0f766e'), '#0f766e');
    $iconKey = trim((string)($input['icon_key'] ?? 'shield'));
    if (!isset(getFactionEmblemCatalog()[$iconKey])) {
        $iconKey = 'shield';
    }
    $priority = max(11, min(95, (int)($input['priority'] ?? 50)));
    $isAdmin = isSiteAdminUser($db, $actorId);
    $actorMem = getUserFactionMembership($db, $factionId, $actorId);
    $actorPriority = $isAdmin ? 999 : (int)($actorMem['priority'] ?? 0);
    $faction = getFactionById($db, $factionId);
    if ($faction && (int)$faction['owner_id'] === $actorId) {
        $actorPriority = 999;
    }

    if (!$isAdmin && $priority >= $actorPriority) {
        $priority = max(11, $actorPriority - 5);
    }

    $permCatalog = getFactionPermissionCatalog();
    $rawPerms = is_array($input['permissions'] ?? null) ? $input['permissions'] : [];
    $cleanPerms = [];
    foreach (array_keys($permCatalog) as $pKey) {
        $cleanPerms[$pKey] = !empty($rawPerms[$pKey]);
    }
    $permJson = json_encode($cleanPerms);

    if ($roleId > 0) {
        $rStmt = $db->prepare('SELECT * FROM faction_roles WHERE id = :rid AND faction_id = :fid LIMIT 1');
        $rStmt->bindValue(':rid', $roleId, SQLITE3_INTEGER);
        $rStmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
        $existing = $rStmt->execute()->fetchArray(SQLITE3_ASSOC);
        if (!$existing) {
            return ['success' => false, 'error' => 'Role tidak ditemukan.'];
        }
        if ((string)$existing['role_key'] === 'leader') {
            return ['success' => false, 'error' => 'Role Leader sistem tidak bisa diubah izinnya.'];
        }
        if (!$isAdmin && (int)$existing['priority'] >= $actorPriority) {
            return ['success' => false, 'error' => 'Tidak bisa mengedit role dengan prioritas setara atau lebih tinggi.'];
        }
        if ($name === '') {
            $name = (string)$existing['name'];
        }
        $upd = $db->prepare('UPDATE faction_roles SET name = :nm, badge_color = :bc, icon_key = :ik, priority = :pr, permissions_json = :pj WHERE id = :rid AND faction_id = :fid');
        $upd->bindValue(':nm', mb_substr($name, 0, 28, 'UTF-8'), SQLITE3_TEXT);
        $upd->bindValue(':bc', $badgeColor, SQLITE3_TEXT);
        $upd->bindValue(':ik', $iconKey, SQLITE3_TEXT);
        $upd->bindValue(':pr', (int)$existing['is_system'] === 1 ? (int)$existing['priority'] : $priority, SQLITE3_INTEGER);
        $upd->bindValue(':pj', $permJson, SQLITE3_TEXT);
        $upd->bindValue(':rid', $roleId, SQLITE3_INTEGER);
        $upd->bindValue(':fid', $factionId, SQLITE3_INTEGER);
        $upd->execute();
        return ['success' => true, 'role_id' => $roleId];
    }

    if (mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 28) {
        return ['success' => false, 'error' => 'Nama custom role harus 2–28 karakter.'];
    }
    $cntStmt = $db->prepare('SELECT COUNT(*) FROM faction_roles WHERE faction_id = :fid AND is_system = 0');
    $cntStmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $customCnt = (int)$cntStmt->execute()->fetchArray(SQLITE3_NUM)[0];
    if (!$isAdmin && $customCnt >= 15) {
        return ['success' => false, 'error' => 'Maksimal 15 custom role per faksi.'];
    }

    $roleKey = 'custom_' . trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($name)) ?? '', '_');
    if ($roleKey === 'custom_') {
        $roleKey = 'custom_role';
    }
    $roleKey .= '_' . random_int(100, 999);

    $ins = $db->prepare('INSERT INTO faction_roles (faction_id, role_key, name, badge_color, icon_key, priority, is_system, permissions_json, created_by) VALUES (:fid, :rk, :nm, :bc, :ik, :pr, 0, :pj, :cb)');
    $ins->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $ins->bindValue(':rk', $roleKey, SQLITE3_TEXT);
    $ins->bindValue(':nm', $name, SQLITE3_TEXT);
    $ins->bindValue(':bc', $badgeColor, SQLITE3_TEXT);
    $ins->bindValue(':ik', $iconKey, SQLITE3_TEXT);
    $ins->bindValue(':pr', $priority, SQLITE3_INTEGER);
    $ins->bindValue(':pj', $permJson, SQLITE3_TEXT);
    $ins->bindValue(':cb', $actorId, SQLITE3_INTEGER);
    $ins->execute();

    return ['success' => true, 'role_id' => (int)$db->lastInsertRowID()];
}

function assignFactionMemberRole(SQLite3 $db, int $factionId, int $actorId, int $targetUserId, int $roleId): array {
    ensureFactionSchema($db);
    if (!factionUserHasPermission($db, $factionId, $actorId, 'manage_roles')) {
        return ['success' => false, 'error' => 'Tidak memiliki izin mengatur role anggota.'];
    }
    $rStmt = $db->prepare('SELECT * FROM faction_roles WHERE id = :rid AND faction_id = :fid LIMIT 1');
    $rStmt->bindValue(':rid', $roleId, SQLITE3_INTEGER);
    $rStmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $role = $rStmt->execute()->fetchArray(SQLITE3_ASSOC);
    if (!$role) {
        return ['success' => false, 'error' => 'Role tidak ditemukan.'];
    }

    $isAdmin = isSiteAdminUser($db, $actorId);
    $faction = getFactionById($db, $factionId);
    $isOwner = $faction && (int)$faction['owner_id'] === $actorId;
    if ((string)$role['role_key'] === 'leader' && !$isAdmin && !$isOwner) {
        return ['success' => false, 'error' => 'Hanya Admin atau Pemilik faksi yang dapat menetapkan role Leader.'];
    }

    if (!$isAdmin && !$isOwner && (int)$role['priority'] >= 20) {
        $ownerPerks = getUserTierPerks($db, max(1, (int)($faction['owner_id'] ?? $actorId)));
        $officerLimit = (int)($ownerPerks['faction_officer_slots'] ?? 3);
        $curOffStmt = $db->prepare('SELECT COUNT(*) FROM faction_members fm JOIN faction_roles fr ON fm.role_id = fr.id WHERE fm.faction_id = :fid AND fr.priority >= 20 AND fr.role_key != "leader"');
        $curOffStmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
        $curOfficers = (int)$curOffStmt->execute()->fetchArray(SQLITE3_NUM)[0];
        if ($curOfficers >= $officerLimit) {
            return ['success' => false, 'error' => "Slot Officer/Custom Staff penuh ({$officerLimit} slot untuk tier pemilik faksi)."];
        }
    }

    $upd = $db->prepare('UPDATE faction_members SET role_id = :rid WHERE faction_id = :fid AND user_id = :uid');
    $upd->bindValue(':rid', $roleId, SQLITE3_INTEGER);
    $upd->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $upd->bindValue(':uid', $targetUserId, SQLITE3_INTEGER);
    $upd->execute();

    return ['success' => true];
}

function getFactionTopics(SQLite3 $db, int $factionId): array {
    ensureFactionSchema($db);
    $stmt = $db->prepare('SELECT * FROM faction_topics WHERE faction_id = :fid ORDER BY sort_order ASC, id ASC');
    $stmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $res = $stmt->execute();
    $out = [];
    while ($res && ($row = $res->fetchArray(SQLITE3_ASSOC))) {
        $out[] = $row;
    }
    return $out;
}

function createFactionTopic(SQLite3 $db, int $factionId, int $actorId, array $input): array {
    ensureFactionSchema($db);
    if (!factionUserHasPermission($db, $factionId, $actorId, 'manage_topics')) {
        return ['success' => false, 'error' => 'Tidak memiliki izin menambah topik chat.'];
    }
    $title = trim((string)($input['title'] ?? ''));
    $desc = trim((string)($input['description'] ?? ''));
    $isReadonly = !empty($input['is_readonly']) ? 1 : 0;
    $slowSec = max(0, min(120, (int)($input['slow_mode_sec'] ?? 0)));
    if (mb_strlen($title, 'UTF-8') < 2 || mb_strlen($title, 'UTF-8') > 30) {
        return ['success' => false, 'error' => 'Judul topik harus 2–30 karakter.'];
    }
    $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($title)) ?? '', '-');
    if ($slug === '') {
        $slug = 'topic-' . random_int(100, 999);
    }
    $cntStmt = $db->prepare('SELECT COUNT(*) FROM faction_topics WHERE faction_id = :fid');
    $cntStmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $cnt = (int)$cntStmt->execute()->fetchArray(SQLITE3_NUM)[0];
    if (!isSiteAdminUser($db, $actorId) && $cnt >= 12) {
        return ['success' => false, 'error' => 'Maksimal 12 topik per faksi.'];
    }
    $ins = $db->prepare('INSERT OR IGNORE INTO faction_topics (faction_id, slug, title, description, topic_type, is_readonly, slow_mode_sec, sort_order, created_by) VALUES (:fid, :sl, :ti, :ds, "custom", :ro, :sm, :so, :cb)');
    $ins->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $ins->bindValue(':sl', $slug, SQLITE3_TEXT);
    $ins->bindValue(':ti', $title, SQLITE3_TEXT);
    $ins->bindValue(':ds', mb_substr($desc, 0, 120, 'UTF-8'), SQLITE3_TEXT);
    $ins->bindValue(':ro', $isReadonly, SQLITE3_INTEGER);
    $ins->bindValue(':sm', $slowSec, SQLITE3_INTEGER);
    $ins->bindValue(':so', $cnt + 1, SQLITE3_INTEGER);
    $ins->bindValue(':cb', $actorId, SQLITE3_INTEGER);
    $ins->execute();

    return ['success' => true, 'topic_id' => (int)$db->lastInsertRowID()];
}

function getUserDailyFcpProgress(SQLite3 $db, int $userId): array {
    ensureFactionSchema($db);
    $rules = getFactionDailyCapRules();
    $dateKey = getFactionDateKey();
    $bucketTotals = ['checkin' => 0, 'quest' => 0, 'social' => 0];
    $totalToday = 0;

    if ($userId > 0) {
        $stmt = $db->prepare('SELECT source, COALESCE(SUM(delta_fcp), 0) AS s FROM faction_point_logs WHERE user_id = :uid AND date_key = :dk AND is_void = 0 GROUP BY source');
        $stmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
        $stmt->bindValue(':dk', $dateKey, SQLITE3_TEXT);
        $res = $stmt->execute();
        while ($res && ($row = $res->fetchArray(SQLITE3_ASSOC))) {
            $src = (string)$row['source'];
            $val = max(0, (int)$row['s']);
            $totalToday += $val;
            foreach ($rules['buckets'] as $bKey => $bCfg) {
                if (in_array($src, $bCfg['sources'], true)) {
                    $bucketTotals[$bKey] += $val;
                }
            }
        }
    }

    return [
        'date_key' => $dateKey,
        'total' => $totalToday,
        'total_cap' => (int)$rules['total'],
        'buckets' => [
            'checkin' => ['earned' => $bucketTotals['checkin'], 'cap' => (int)$rules['buckets']['checkin']['cap']],
            'quest' => ['earned' => $bucketTotals['quest'], 'cap' => (int)$rules['buckets']['quest']['cap']],
            'social' => ['earned' => $bucketTotals['social'], 'cap' => (int)$rules['buckets']['social']['cap']],
        ],
    ];
}

function recomputeFactionPeriodStats(SQLite3 $db, int $factionId, string $periodKey): void {
    $totStmt = $db->prepare('SELECT COALESCE(SUM(total_fcp), 0), COUNT(*) FROM faction_user_period_stats WHERE period_key = :pk AND faction_id = :fid AND total_fcp > 0');
    $totStmt->bindValue(':pk', $periodKey, SQLITE3_TEXT);
    $totStmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $totRow = $totStmt->execute()->fetchArray(SQLITE3_NUM);
    $totalFcp = $totRow ? (int)$totRow[0] : 0;

    $actStmt = $db->prepare('SELECT COALESCE(SUM(total_fcp), 0), COUNT(*) FROM faction_user_period_stats WHERE period_key = :pk AND faction_id = :fid AND total_fcp >= 10');
    $actStmt->bindValue(':pk', $periodKey, SQLITE3_TEXT);
    $actStmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $actRow = $actStmt->execute()->fetchArray(SQLITE3_NUM);
    $activeFcpSum = $actRow ? (int)$actRow[0] : 0;
    $activeMembers = $actRow ? (int)$actRow[1] : 0;

    $avgActive = $activeMembers > 0 ? ($activeFcpSum / $activeMembers) : 0.0;
    $weightedScore = (int)round(($totalFcp * 0.4) + ($avgActive * 15.0 * 0.6));

    $up = $db->prepare('
        INSERT INTO faction_period_stats (period_key, faction_id, total_fcp, active_members, weighted_score, updated_at)
        VALUES (:pk, :fid, :tot, :act, :ws, CURRENT_TIMESTAMP)
        ON CONFLICT(period_key, faction_id) DO UPDATE SET
            total_fcp = excluded.total_fcp,
            active_members = excluded.active_members,
            weighted_score = excluded.weighted_score,
            updated_at = CURRENT_TIMESTAMP
    ');
    $up->bindValue(':pk', $periodKey, SQLITE3_TEXT);
    $up->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $up->bindValue(':tot', $totalFcp, SQLITE3_INTEGER);
    $up->bindValue(':act', $activeMembers, SQLITE3_INTEGER);
    $up->bindValue(':ws', $weightedScore, SQLITE3_INTEGER);
    $up->execute();

    ensureDefaultWeeklyFactionQuests($db, $factionId, $periodKey);
    $qUp = $db->prepare('
        UPDATE faction_quests
        SET current_value = :tot,
            completed_at = CASE WHEN completed_at IS NULL AND :tot >= target_value THEN CURRENT_TIMESTAMP ELSE completed_at END
        WHERE faction_id = :fid AND period_key = :pk
    ');
    $qUp->bindValue(':tot', $totalFcp, SQLITE3_INTEGER);
    $qUp->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $qUp->bindValue(':pk', $periodKey, SQLITE3_TEXT);
    $qUp->execute();
}

function awardFactionFcp(SQLite3 $db, int $userId, string $source, ?int $customPoints = null, string $refId = '', string $note = ''): array {
    if ($userId <= 0) {
        return ['awarded' => 0];
    }
    ensureFactionSchema($db);
    $primary = getUserPrimaryFaction($db, $userId);
    if (!$primary) {
        return ['awarded' => 0, 'reason' => 'no_primary_faction'];
    }
    $factionId = (int)$primary['id'];
    $rules = getFactionDailyCapRules();
    $base = $customPoints ?? (int)($rules['source_points'][$source] ?? 0);
    if ($base <= 0) {
        return ['awarded' => 0];
    }

    $progress = getUserDailyFcpProgress($db, $userId);
    $totalRem = max(0, $progress['total_cap'] - $progress['total']);
    if ($totalRem <= 0) {
        return ['awarded' => 0, 'reason' => 'daily_total_cap'];
    }

    $bucketKey = '';
    foreach ($rules['buckets'] as $bKey => $bCfg) {
        if (in_array($source, $bCfg['sources'], true)) {
            $bucketKey = $bKey;
            break;
        }
    }
    $bucketRem = $totalRem;
    if ($bucketKey !== '' && isset($progress['buckets'][$bucketKey])) {
        $b = $progress['buckets'][$bucketKey];
        $bucketRem = max(0, $b['cap'] - $b['earned']);
    }
    $awarded = min($base, $totalRem, $bucketRem);
    if ($awarded <= 0) {
        return ['awarded' => 0, 'reason' => 'daily_bucket_cap'];
    }

    $periodKey = getFactionPeriodKey();
    $dateKey = getFactionDateKey();
    $ins = $db->prepare('INSERT INTO faction_point_logs (faction_id, user_id, period_key, date_key, source, ref_id, delta_fcp, note, is_void) VALUES (:fid, :uid, :pk, :dk, :src, :ref, :df, :nt, 0)');
    $ins->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $ins->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $ins->bindValue(':pk', $periodKey, SQLITE3_TEXT);
    $ins->bindValue(':dk', $dateKey, SQLITE3_TEXT);
    $ins->bindValue(':src', $source, SQLITE3_TEXT);
    $ins->bindValue(':ref', $refId, SQLITE3_TEXT);
    $ins->bindValue(':df', $awarded, SQLITE3_INTEGER);
    $ins->bindValue(':nt', $note, SQLITE3_TEXT);
    $ins->execute();

    $checkinInc = 0;
    if ($source === 'checkin') {
        $chkS = $db->prepare('SELECT last_checkin_date FROM faction_user_period_stats WHERE period_key = :pk AND faction_id = :fid AND user_id = :uid LIMIT 1');
        $chkS->bindValue(':pk', $periodKey, SQLITE3_TEXT);
        $chkS->bindValue(':fid', $factionId, SQLITE3_INTEGER);
        $chkS->bindValue(':uid', $userId, SQLITE3_INTEGER);
        $chkRow = $chkS->execute()->fetchArray(SQLITE3_NUM);
        if (!$chkRow || (string)$chkRow[0] !== $dateKey) {
            $checkinInc = 1;
        }
    }

    $ups = $db->prepare('
        INSERT INTO faction_user_period_stats (period_key, faction_id, user_id, total_fcp, checkin_days, last_checkin_date, last_activity_at)
        VALUES (:pk, :fid, :uid, :df, :ci, :lcd, CURRENT_TIMESTAMP)
        ON CONFLICT(period_key, faction_id, user_id) DO UPDATE SET
            total_fcp = total_fcp + excluded.total_fcp,
            checkin_days = checkin_days + excluded.checkin_days,
            last_checkin_date = CASE WHEN excluded.checkin_days > 0 THEN excluded.last_checkin_date ELSE faction_user_period_stats.last_checkin_date END,
            last_activity_at = CURRENT_TIMESTAMP
    ');
    $ups->bindValue(':pk', $periodKey, SQLITE3_TEXT);
    $ups->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $ups->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $ups->bindValue(':df', $awarded, SQLITE3_INTEGER);
    $ups->bindValue(':ci', $checkinInc, SQLITE3_INTEGER);
    $ups->bindValue(':lcd', $checkinInc > 0 ? $dateKey : '', SQLITE3_TEXT);
    $ups->execute();

    recomputeFactionPeriodStats($db, $factionId, $periodKey);
    return ['awarded' => $awarded, 'faction_id' => $factionId, 'period_key' => $periodKey];
}

function rollbackUserFactionFcp(SQLite3 $db, int $userId): void {
    if ($userId <= 0) {
        return;
    }
    ensureFactionSchema($db);
    $periodKey = getFactionPeriodKey();
    $fStmt = $db->prepare('SELECT DISTINCT faction_id FROM faction_point_logs WHERE user_id = :uid AND period_key = :pk AND is_void = 0');
    $fStmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $fStmt->bindValue(':pk', $periodKey, SQLITE3_TEXT);
    $res = $fStmt->execute();
    $fids = [];
    while ($res && ($row = $res->fetchArray(SQLITE3_NUM))) {
        $fids[] = (int)$row[0];
    }
    if (empty($fids)) {
        return;
    }

    $voidStmt = $db->prepare('UPDATE faction_point_logs SET is_void = 1 WHERE user_id = :uid AND period_key = :pk');
    $voidStmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $voidStmt->bindValue(':pk', $periodKey, SQLITE3_TEXT);
    $voidStmt->execute();

    $zeroStmt = $db->prepare('UPDATE faction_user_period_stats SET total_fcp = 0 WHERE user_id = :uid AND period_key = :pk');
    $zeroStmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $zeroStmt->bindValue(':pk', $periodKey, SQLITE3_TEXT);
    $zeroStmt->execute();

    foreach ($fids as $fid) {
        recomputeFactionPeriodStats($db, $fid, $periodKey);
    }
}

function getFactionLeaderboard(SQLite3 $db, ?string $periodKey = null, int $limit = 30): array {
    ensureFactionSchema($db);
    $pk = $periodKey ?: getFactionPeriodKey();
    $stmt = $db->prepare('
        SELECT f.*,
               COALESCE(fps.total_fcp, 0) AS total_fcp,
               COALESCE(fps.active_members, 0) AS active_members,
               COALESCE(fps.weighted_score, 0) AS weighted_score,
               (SELECT COUNT(*) FROM faction_members fm WHERE fm.faction_id = f.id) AS member_count
        FROM factions f
        LEFT JOIN faction_period_stats fps ON fps.faction_id = f.id AND fps.period_key = :pk
        WHERE f.is_active = 1
        ORDER BY weighted_score DESC, total_fcp DESC, member_count DESC, f.id ASC
        LIMIT :lim
    ');
    $stmt->bindValue(':pk', $pk, SQLITE3_TEXT);
    $stmt->bindValue(':lim', $limit, SQLITE3_INTEGER);
    $res = $stmt->execute();
    $rows = [];
    while ($res && ($row = $res->fetchArray(SQLITE3_ASSOC))) {
        $mc = (int)$row['member_count'];
        $row['division'] = $mc > 1000 ? 'Mega' : ($mc > 250 ? 'Guild' : 'Squad');
        $rows[] = $row;
    }
    return $rows;
}

function postFactionMessage(SQLite3 $db, ?SQLite3 $stikerDb, int $factionId, int $topicId, int $userId, array $postData, array $filesData = []): array {
    ensureFactionSchema($db);
    if ($userId <= 0) {
        return ['success' => false, 'http' => 401, 'error' => 'Silakan login terlebih dahulu.'];
    }
    $mem = getUserFactionMembership($db, $factionId, $userId);
    $isAdmin = isSiteAdminUser($db, $userId);
    if (!$mem && !$isAdmin) {
        return ['success' => false, 'http' => 403, 'error' => 'Gabung ke faksi untuk mengirim pesan di chat faksi.'];
    }
    if ($mem && !empty($mem['muted_until']) && strtotime((string)$mem['muted_until']) > time() && !$isAdmin) {
        return ['success' => false, 'http' => 403, 'error' => 'Kamu sedang di-mute sementara di chat faksi ini.'];
    }

    $tStmt = $db->prepare('SELECT * FROM faction_topics WHERE id = :tid AND faction_id = :fid LIMIT 1');
    $tStmt->bindValue(':tid', $topicId, SQLITE3_INTEGER);
    $tStmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $topic = $tStmt->execute()->fetchArray(SQLITE3_ASSOC);
    if (!$topic) {
        return ['success' => false, 'http' => 404, 'error' => 'Topik chat tidak ditemukan.'];
    }
    if ((int)$topic['is_readonly'] === 1 && !factionUserHasPermission($db, $factionId, $userId, 'post_announcement')) {
        return ['success' => false, 'http' => 403, 'error' => 'Topik ini khusus pengumuman Leader / Officer / Admin.'];
    }

    $perks = getUserTierPerks($db, $userId);
    $slowSec = max((int)ceil((float)($perks['server_cooldown_sec'] ?? 3.5)), (int)$topic['slow_mode_sec']);
    if ($slowSec > 0 && !$isAdmin && !factionUserHasPermission($db, $factionId, $userId, 'post_announcement')) {
        $lastStmt = $db->prepare('SELECT created_at FROM faction_messages WHERE topic_id = :tid AND user_id = :uid AND is_deleted = 0 ORDER BY id DESC LIMIT 1');
        $lastStmt->bindValue(':tid', $topicId, SQLITE3_INTEGER);
        $lastStmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
        $lastRow = $lastStmt->execute()->fetchArray(SQLITE3_NUM);
        if ($lastRow && (time() - strtotime((string)$lastRow[0])) < $slowSec) {
            return ['success' => false, 'http' => 429, 'error' => "Slow mode aktif: tunggu {$slowSec} detik sebelum kirim pesan lagi."];
        }
    }

    $rawMessage = trim((string)($postData['message'] ?? ''));
    if (mb_strlen($rawMessage, 'UTF-8') > 1200) {
        return ['success' => false, 'http' => 400, 'error' => 'Pesan maksimal 1200 karakter.'];
    }

    $imageUrl = '';
    if (isset($filesData['chat_image']) && !is_array($filesData['chat_image']['name'])) {
        $imgErr = $filesData['chat_image']['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($imgErr !== UPLOAD_ERR_NO_FILE) {
            $maxBytes = 2 * 1024 * 1024;
            if ($imgErr === UPLOAD_ERR_INI_SIZE || $imgErr === UPLOAD_ERR_FORM_SIZE || ((int)($filesData['chat_image']['size'] ?? 0) > $maxBytes)) {
                return ['success' => false, 'http' => 400, 'error' => 'Ukuran gambar maksimal 2 MB.'];
            }
            $allowGif = !empty($perks['faction_chat_allow_gif']);
            $upload = handleImageUpload($filesData['chat_image'], $allowGif, $maxBytes, [
                'sub_dir' => 'faction_chat',
                'date_partition' => true,
                'target_webp_p' => (int)($perks['faction_chat_webp_p'] ?? 360),
            ]);
            if (empty($upload['success'])) {
                return ['success' => false, 'http' => 400, 'error' => (string)($upload['error'] ?? 'Upload gagal.')];
            }
            $imageUrl = (string)$upload['path'];
        }
    }

    $rawSticker = trim((string)($postData['sticker_path'] ?? ''));
    $stickerPath = '';
    if ($rawSticker !== '') {
        if ($stikerDb instanceof SQLite3 && function_exists('userOwnsSticker') && !userOwnsSticker($stikerDb, $userId, $rawSticker)) {
            return ['success' => false, 'http' => 400, 'error' => 'Stiker tidak valid atau bukan milik akun Anda.'];
        }
        $stickerPath = ltrim($rawSticker, '/');
    }

    if ($rawMessage === '' && $imageUrl === '' && $stickerPath === '') {
        return ['success' => false, 'http' => 400, 'error' => 'Tulis pesan, gambar, atau pilih stiker untuk dikirim.'];
    }

    $replyToId = (int)($postData['reply_to_id'] ?? 0);
    if ($replyToId > 0) {
        $rpChk = $db->prepare('SELECT id FROM faction_messages WHERE id = :id AND faction_id = :fid AND is_deleted = 0 LIMIT 1');
        $rpChk->bindValue(':id', $replyToId, SQLITE3_INTEGER);
        $rpChk->bindValue(':fid', $factionId, SQLITE3_INTEGER);
        if (!$rpChk->execute()->fetchArray(SQLITE3_NUM)) {
            $replyToId = 0;
        }
    }

    $cleanText = $rawMessage !== '' && function_exists('censorMessage') ? (string)censorMessage($rawMessage)['text'] : $rawMessage;
    $ins = $db->prepare('INSERT INTO faction_messages (faction_id, topic_id, user_id, reply_to_id, message, image_url, sticker_path) VALUES (:fid, :tid, :uid, :rid, :msg, :img, :stk)');
    $ins->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $ins->bindValue(':tid', $topicId, SQLITE3_INTEGER);
    $ins->bindValue(':uid', $userId, SQLITE3_INTEGER);
    if ($replyToId > 0) {
        $ins->bindValue(':rid', $replyToId, SQLITE3_INTEGER);
    } else {
        $ins->bindValue(':rid', null, SQLITE3_NULL);
    }
    $ins->bindValue(':msg', $cleanText, SQLITE3_TEXT);
    $ins->bindValue(':img', $imageUrl, SQLITE3_TEXT);
    $ins->bindValue(':stk', $stickerPath, SQLITE3_TEXT);
    $ins->execute();
    $msgId = (int)$db->lastInsertRowID();

    $fcpRes = awardFactionFcp($db, $userId, 'chat', null, 'fmsg_' . $msgId, 'Faction chat');
    return ['success' => true, 'message_id' => $msgId, 'fcp_awarded' => (int)($fcpRes['awarded'] ?? 0)];
}

function fetchFactionMessages(SQLite3 $db, int $factionId, int $topicId, int $sinceId = 0, int $limit = 60, int $viewerId = 0): array {
    ensureFactionSchema($db);
    $stmt = $db->prepare('
        SELECT fm.*, u.username, u.avatar_url, u.role AS site_role, COALESCE(u.ql_level, 1) AS ql_level,
               COALESCE(fr.name, "Visitor") AS faction_role_name,
               COALESCE(fr.badge_color, "#64748b") AS faction_role_color,
               COALESCE(fr.role_key, "visitor") AS faction_role_key,
               rm.message AS reply_message, ru.username AS reply_username
        FROM faction_messages fm
        JOIN users u ON fm.user_id = u.id
        LEFT JOIN faction_members mem ON mem.faction_id = fm.faction_id AND mem.user_id = fm.user_id
        LEFT JOIN faction_roles fr ON mem.role_id = fr.id
        LEFT JOIN faction_messages rm ON fm.reply_to_id = rm.id AND rm.is_deleted = 0
        LEFT JOIN users ru ON rm.user_id = ru.id
        WHERE fm.faction_id = :fid AND fm.topic_id = :tid AND fm.is_deleted = 0 AND fm.id > :since
        ORDER BY fm.id DESC
        LIMIT :lim
    ');
    $stmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $stmt->bindValue(':tid', $topicId, SQLITE3_INTEGER);
    $stmt->bindValue(':since', max(0, $sinceId), SQLITE3_INTEGER);
    $stmt->bindValue(':lim', max(1, min(100, $limit)), SQLITE3_INTEGER);
    $res = $stmt->execute();
    $rows = [];
    $msgIds = [];
    while ($res && ($row = $res->fetchArray(SQLITE3_ASSOC))) {
        $rows[] = $row;
        $msgIds[] = (int)$row['id'];
    }
    $rows = array_reverse($rows);

    $reactionsByMsg = [];
    if (!empty($msgIds)) {
        $ph = implode(',', array_fill(0, count($msgIds), '?'));
        $sql = "SELECT message_id, emoji, COUNT(*) AS cnt, MAX(CASE WHEN user_id = ? THEN 1 ELSE 0 END) AS mine FROM faction_message_reactions WHERE message_id IN ({$ph}) GROUP BY message_id, emoji";
        $rStmt = $db->prepare($sql);
        if ($rStmt) {
            $rStmt->bindValue(1, $viewerId, SQLITE3_INTEGER);
            foreach ($msgIds as $idx => $mid) {
                $rStmt->bindValue($idx + 2, $mid, SQLITE3_INTEGER);
            }
            $rRes = $rStmt->execute();
            while ($rRes && ($rr = $rRes->fetchArray(SQLITE3_ASSOC))) {
                $reactionsByMsg[(int)$rr['message_id']][] = [
                    'emoji' => (string)$rr['emoji'],
                    'count' => (int)$rr['cnt'],
                    'mine' => ((int)$rr['mine'] === 1),
                ];
            }
        }
    }

    $items = [];
    foreach ($rows as $r) {
        $mid = (int)$r['id'];
        $siteRoleLower = strtolower(trim((string)($r['site_role'] ?? '')));
        $roleLabel = (string)$r['faction_role_name'];
        $roleColor = sanitizeSolidHexColor((string)$r['faction_role_color'], '#64748b');
        if ((string)($r['faction_role_key'] ?? '') === 'visitor' && in_array($siteRoleLower, ['admin', 'superadmin'], true)) {
            $roleLabel = $siteRoleLower === 'superadmin' ? 'Superadmin' : 'Site Admin';
            $roleColor = '#09090b';
        }
        $items[] = [
            'id' => $mid,
            'user_id' => (int)$r['user_id'],
            'username' => (string)$r['username'],
            'is_mine' => ($viewerId > 0 && $viewerId === (int)$r['user_id']),
            'avatar_html' => getAvatarHtml((string)$r['username'], (string)($r['avatar_url'] ?? ''), 30),
            'badge_html' => getAdminCheckmarkHtml((string)($r['site_role'] ?? 'user'), 13, (int)($r['ql_level'] ?? 1)),
            'faction_role_name' => $roleLabel,
            'faction_role_color' => $roleColor,
            'message' => (string)($r['message'] ?? ''),
            'image_url' => (string)($r['image_url'] ?? ''),
            'sticker_url' => (string)($r['sticker_path'] ?? ''),
            'reply_to_id' => $r['reply_to_id'] ? (int)$r['reply_to_id'] : 0,
            'reply_username' => (string)($r['reply_username'] ?? ''),
            'reply_message' => (string)($r['reply_message'] ?? ''),
            'is_pinned' => ((int)$r['is_pinned'] === 1),
            'reactions' => $reactionsByMsg[$mid] ?? [],
            'time_str' => function_exists('formatLocalTime') ? formatLocalTime((string)$r['created_at'], 'H:i') : substr((string)$r['created_at'], 11, 5),
        ];
    }
    return $items;
}

function toggleFactionMessageReaction(SQLite3 $db, int $factionId, int $messageId, int $userId, string $emoji): array {
    ensureFactionSchema($db);
    if ($userId <= 0) {
        return ['success' => false, 'http' => 401, 'error' => 'Silakan login terlebih dahulu.'];
    }
    if (!getUserFactionMembership($db, $factionId, $userId) && !isSiteAdminUser($db, $userId)) {
        return ['success' => false, 'http' => 403, 'error' => 'Gabung ke faksi untuk memberi reaksi di chat.'];
    }
    $allowed = ['👍', '❤️', '🔥', '🎯', '⚡'];
    if (!in_array($emoji, $allowed, true)) {
        return ['success' => false, 'error' => 'Emoji reaksi tidak valid.'];
    }
    $mChk = $db->prepare('SELECT id FROM faction_messages WHERE id = :mid AND faction_id = :fid AND is_deleted = 0 LIMIT 1');
    $mChk->bindValue(':mid', $messageId, SQLITE3_INTEGER);
    $mChk->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    if (!$mChk->execute()->fetchArray(SQLITE3_NUM)) {
        return ['success' => false, 'error' => 'Pesan tidak ditemukan.'];
    }
    $chk = $db->prepare('SELECT id FROM faction_message_reactions WHERE message_id = :mid AND user_id = :uid AND emoji = :em LIMIT 1');
    $chk->bindValue(':mid', $messageId, SQLITE3_INTEGER);
    $chk->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $chk->bindValue(':em', $emoji, SQLITE3_TEXT);
    $ex = $chk->execute()->fetchArray(SQLITE3_NUM);
    if ($ex) {
        $del = $db->prepare('DELETE FROM faction_message_reactions WHERE id = :id');
        $del->bindValue(':id', (int)$ex[0], SQLITE3_INTEGER);
        $del->execute();
        return ['success' => true, 'active' => false];
    }
    $ins = $db->prepare('INSERT INTO faction_message_reactions (message_id, user_id, emoji) VALUES (:mid, :uid, :em)');
    $ins->bindValue(':mid', $messageId, SQLITE3_INTEGER);
    $ins->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $ins->bindValue(':em', $emoji, SQLITE3_TEXT);
    $ins->execute();
    return ['success' => true, 'active' => true];
}

function getFactionQuestsWithProgress(SQLite3 $db, int $factionId, int $userId, ?string $periodKey = null): array {
    ensureFactionSchema($db);
    $pk = $periodKey ?: getFactionPeriodKey();
    ensureDefaultWeeklyFactionQuests($db, $factionId, $pk);

    $stmt = $db->prepare('
        SELECT fq.*,
               EXISTS(SELECT 1 FROM faction_quest_claims fqc WHERE fqc.user_id = :uid AND fqc.period_key = fq.period_key AND fqc.quest_key = fq.quest_key) AS is_claimed
        FROM faction_quests fq
        WHERE fq.faction_id = :fid AND fq.period_key = :pk
        ORDER BY fq.is_custom ASC, fq.target_value ASC, fq.id ASC
    ');
    $stmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $stmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $stmt->bindValue(':pk', $pk, SQLITE3_TEXT);
    $res = $stmt->execute();
    $out = [];
    while ($res && ($row = $res->fetchArray(SQLITE3_ASSOC))) {
        $row['is_claimed'] = ((int)$row['is_claimed'] === 1);
        $row['is_completed'] = ((int)$row['current_value'] >= (int)$row['target_value']);
        $out[] = $row;
    }
    return $out;
}

function claimFactionQuest(SQLite3 $db, int $factionId, int $userId, string $questKey): array {
    ensureFactionSchema($db);
    if ($userId <= 0) {
        return ['success' => false, 'error' => 'Login diperlukan.'];
    }
    $mem = getUserFactionMembership($db, $factionId, $userId);
    if (!$mem) {
        return ['success' => false, 'error' => 'Gabung ke faksi untuk klaim misi faksi.'];
    }
    $pk = getFactionPeriodKey();
    $qStmt = $db->prepare('SELECT * FROM faction_quests WHERE faction_id = :fid AND period_key = :pk AND quest_key = :qk LIMIT 1');
    $qStmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $qStmt->bindValue(':pk', $pk, SQLITE3_TEXT);
    $qStmt->bindValue(':qk', $questKey, SQLITE3_TEXT);
    $quest = $qStmt->execute()->fetchArray(SQLITE3_ASSOC);
    if (!$quest) {
        return ['success' => false, 'error' => 'Misi faksi tidak ditemukan.'];
    }
    if ((int)$quest['current_value'] < (int)$quest['target_value']) {
        return ['success' => false, 'error' => 'Target misi faksi belum tercapai.'];
    }

    // Eligibility check: user must have contributed at least 10 FCP this week
    $uStat = $db->prepare('SELECT total_fcp FROM faction_user_period_stats WHERE period_key = :pk AND faction_id = :fid AND user_id = :uid LIMIT 1');
    $uStat->bindValue(':pk', $pk, SQLITE3_TEXT);
    $uStat->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $uStat->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $uRow = $uStat->execute()->fetchArray(SQLITE3_NUM);
    if (!$uRow || (int)$uRow[0] < 10) {
        return ['success' => false, 'error' => 'Minimal kontribusi 10 FCP minggu ini untuk klaim peti misi faksi.'];
    }

    $ins = $db->prepare('INSERT OR IGNORE INTO faction_quest_claims (faction_id, user_id, period_key, quest_key) VALUES (:fid, :uid, :pk, :qk)');
    $ins->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $ins->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $ins->bindValue(':pk', $pk, SQLITE3_TEXT);
    $ins->bindValue(':qk', $questKey, SQLITE3_TEXT);
    $ins->execute();
    if ($db->changes() <= 0) {
        return ['success' => false, 'error' => 'Misi ini sudah pernah kamu klaim minggu ini.'];
    }

    $perks = getUserTierPerks($db, $userId);
    $bonusPct = (int)($perks['faction_qle_win_bonus_pct'] ?? 0);
    $baseQle = (int)$quest['reward_qle'];
    $finalQle = (int)round($baseQle * (1 + ($bonusPct / 100)));
    if (function_exists('awardUserQle')) {
        awardUserQle($db, $userId, $finalQle, 'faction_quest_' . $questKey, 'Misi Faksi: ' . $quest['title'], true);
    }
    return ['success' => true, 'qle_awarded' => $finalQle];
}

function getFactionTopicPollState(SQLite3 $db, int $factionId, int $topicId): array {
    ensureFactionSchema($db);
    $mStmt = $db->prepare('SELECT COALESCE(MAX(id), 0) FROM faction_messages WHERE faction_id = :fid AND topic_id = :tid AND is_deleted = 0');
    $mStmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $mStmt->bindValue(':tid', $topicId, SQLITE3_INTEGER);
    $maxId = (int)($mStmt->execute()->fetchArray(SQLITE3_NUM)[0] ?? 0);

    $rStmt = $db->prepare('
        SELECT COUNT(*) AS cnt, COALESCE(MAX(fmr.id), 0) AS max_rid
        FROM faction_message_reactions fmr
        JOIN faction_messages fm ON fmr.message_id = fm.id
        WHERE fm.faction_id = :fid AND fm.topic_id = :tid AND fm.is_deleted = 0
    ');
    $rStmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $rStmt->bindValue(':tid', $topicId, SQLITE3_INTEGER);
    $rRow = $rStmt->execute()->fetchArray(SQLITE3_NUM) ?: [0, 0];
    $reactCnt = (int)($rRow[0] ?? 0);
    $reactMaxId = (int)($rRow[1] ?? 0);

    return [
        'max_id' => $maxId,
        'sig' => $maxId . ':' . $reactCnt . ':' . $reactMaxId,
    ];
}

function getFactionTrophies(SQLite3 $db, int $factionId, int $limit = 12): array {
    ensureFactionSchema($db);
    $stmt = $db->prepare('SELECT * FROM faction_trophies WHERE faction_id = :fid ORDER BY period_key DESC, rank_pos ASC LIMIT :lim');
    $stmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
    $stmt->bindValue(':lim', max(1, min(50, $limit)), SQLITE3_INTEGER);
    $res = $stmt->execute();
    $out = [];
    while ($res && ($row = $res->fetchArray(SQLITE3_ASSOC))) {
        $out[] = $row;
    }
    return $out;
}

function creditFactionQleSafe(SQLite3 $db, int $userId, int $amount, string $source, string $note): int {
    if ($userId <= 0 || $amount <= 0) {
        return 0;
    }
    static $hasXpTablesByDb = [];
    $dbId = spl_object_id($db);
    if (!isset($hasXpTablesByDb[$dbId])) {
        $hasXpTablesByDb[$dbId] = (bool)$db->querySingle("SELECT 1 FROM sqlite_master WHERE type='table' AND name='ql_xp_logs' LIMIT 1");
    }
    if ($hasXpTablesByDb[$dbId] && function_exists('awardUserQle')) {
        $res = awardUserQle($db, $userId, $amount, $source, $note, false, false);
        return (int)($res['awarded'] ?? $amount);
    }

    $upd = $db->prepare('UPDATE users SET qle = COALESCE(qle, 0) + :amt WHERE id = :uid');
    $upd->bindValue(':amt', $amount, SQLITE3_INTEGER);
    $upd->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $upd->execute();
    return $amount;
}

function settleFactionPeriod(SQLite3 $db, ?string $targetPeriodKey = null, bool $allowCurrentPeriod = false): array {
    $tz = new DateTimeZone('Asia/Jakarta');
    $currentPk = (new DateTimeImmutable('now', $tz))->format('o-\WW');
    $pk = ($targetPeriodKey !== null && trim($targetPeriodKey) !== '')
        ? trim($targetPeriodKey)
        : (new DateTimeImmutable('now', $tz))->modify('-7 days')->format('o-\WW');

    if (!$allowCurrentPeriod && $pk === $currentPk) {
        return ['success' => false, 'error' => 'Periode minggu berjalan belum berakhir untuk ditutup buku.'];
    }

    $chk = $db->prepare('SELECT id, winner_faction_id, summary_json FROM faction_seasons WHERE period_key = :pk AND period_type = "weekly" LIMIT 1');
    $chk->bindValue(':pk', $pk, SQLITE3_TEXT);
    $existing = $chk->execute()->fetchArray(SQLITE3_ASSOC);
    if ($existing) {
        return [
            'success' => true,
            'already_settled' => true,
            'period_key' => $pk,
            'winner_faction_id' => $existing['winner_faction_id'] ? (int)$existing['winner_faction_id'] : null,
        ];
    }

    $board = getFactionLeaderboard($db, $pk, 50);
    $ranked = array_values(array_filter($board, static fn(array $r): bool => (int)$r['total_fcp'] > 0 && (int)$r['active_members'] > 0));

    $basePrizes = [1 => 120, 2 => 80, 3 => 50];
    $rankTitles = [1 => 'Juara #1 Mingguan', 2 => 'Runner-up #2 Mingguan', 3 => 'Peringkat #3 Mingguan'];
    $winnerId = !empty($ranked) ? (int)$ranked[0]['id'] : null;
    $awardedMembers = 0;
    $trophiesAwarded = 0;

    $db->exec('BEGIN IMMEDIATE');
    try {
        $reChk = $db->prepare('SELECT id FROM faction_seasons WHERE period_key = :pk AND period_type = "weekly" LIMIT 1');
        $reChk->bindValue(':pk', $pk, SQLITE3_TEXT);
        if ($reChk->execute()->fetchArray(SQLITE3_NUM)) {
            $db->exec('COMMIT');
            return ['success' => true, 'already_settled' => true, 'period_key' => $pk];
        }

        foreach ($ranked as $idx => $fac) {
            $rank = $idx + 1;
            $fid = (int)$fac['id'];

            // Division progression for next week
            $curDiv = (string)($fac['division'] ?? 'Bronze');
            $nextDiv = $curDiv;
            $score = (int)$fac['weighted_score'];
            if ($rank === 1 && $score >= 500) {
                $nextDiv = match ($curDiv) {
                    'Bronze' => 'Silver',
                    'Silver' => 'Gold',
                    'Gold' => 'Apex',
                    default => $curDiv,
                };
            } elseif ($rank <= 3 && $curDiv === 'Bronze' && $score >= 300) {
                $nextDiv = 'Silver';
            }
            if ($nextDiv !== $curDiv) {
                $dUp = $db->prepare('UPDATE factions SET division = :dv WHERE id = :fid');
                $dUp->bindValue(':dv', $nextDiv, SQLITE3_TEXT);
                $dUp->bindValue(':fid', $fid, SQLITE3_INTEGER);
                $dUp->execute();
            }

            if ($rank <= 3) {
                $tIns = $db->prepare('INSERT OR IGNORE INTO faction_trophies (faction_id, period_key, rank_pos, division, weighted_score, total_fcp, active_members, title) VALUES (:fid, :pk, :rk, :dv, :ws, :tf, :am, :ti)');
                $tIns->bindValue(':fid', $fid, SQLITE3_INTEGER);
                $tIns->bindValue(':pk', $pk, SQLITE3_TEXT);
                $tIns->bindValue(':rk', $rank, SQLITE3_INTEGER);
                $tIns->bindValue(':dv', $nextDiv, SQLITE3_TEXT);
                $tIns->bindValue(':ws', $score, SQLITE3_INTEGER);
                $tIns->bindValue(':tf', (int)$fac['total_fcp'], SQLITE3_INTEGER);
                $tIns->bindValue(':am', (int)$fac['active_members'], SQLITE3_INTEGER);
                $tIns->bindValue(':ti', $rankTitles[$rank], SQLITE3_TEXT);
                $tIns->execute();
                if ($db->changes() > 0) {
                    $trophiesAwarded++;
                }

                $baseQle = $basePrizes[$rank];
                $mStmt = $db->prepare('
                    SELECT fm.user_id
                    FROM faction_members fm
                    JOIN faction_user_period_stats ups
                      ON ups.faction_id = fm.faction_id AND ups.user_id = fm.user_id AND ups.period_key = :pk
                    WHERE fm.faction_id = :fid AND fm.is_primary = 1 AND ups.total_fcp >= 10
                ');
                $mStmt->bindValue(':pk', $pk, SQLITE3_TEXT);
                $mStmt->bindValue(':fid', $fid, SQLITE3_INTEGER);
                $mRes = $mStmt->execute();
                while ($mRes && ($mr = $mRes->fetchArray(SQLITE3_NUM))) {
                    $memUid = (int)$mr[0];
                    $perks = getUserTierPerks($db, $memUid);
                    $bonusPct = (int)($perks['faction_qle_win_bonus_pct'] ?? 0);
                    $finalQle = (int)round($baseQle * (1 + ($bonusPct / 100)));
                    creditFactionQleSafe($db, $memUid, $finalQle, 'faction_weekly_' . $pk, "{$rankTitles[$rank]} ({$fac['name']})");

                    $nIns = $db->prepare('INSERT INTO notifications (user_id, from_user_id, type, message, link) VALUES (:uid, :uid, "faction", :msg, :lnk)');
                    $nIns->bindValue(':uid', $memUid, SQLITE3_INTEGER);
                    $nIns->bindValue(':msg', "{$fac['name']} meraih {$rankTitles[$rank]} ({$pk})! +{$finalQle} QLE dikreditkan.");
                    $nIns->bindValue(':lnk', 'factions/' . (string)$fac['slug']);
                    $nIns->execute();
                    $awardedMembers++;
                }
            }
        }

        $summary = [
            'period_key' => $pk,
            'ranked_count' => count($ranked),
            'trophies_awarded' => $trophiesAwarded,
            'members_rewarded' => $awardedMembers,
            'top_3' => array_map(static fn(array $r): array => [
                'id' => (int)$r['id'],
                'name' => (string)$r['name'],
                'short_code' => (string)$r['short_code'],
                'weighted_score' => (int)$r['weighted_score'],
                'total_fcp' => (int)$r['total_fcp'],
            ], array_slice($ranked, 0, 3)),
        ];

        $sIns = $db->prepare('INSERT OR IGNORE INTO faction_seasons (period_key, period_type, winner_faction_id, summary_json) VALUES (:pk, "weekly", :wid, :sj)');
        $sIns->bindValue(':pk', $pk, SQLITE3_TEXT);
        if ($winnerId !== null) {
            $sIns->bindValue(':wid', $winnerId, SQLITE3_INTEGER);
        } else {
            $sIns->bindValue(':wid', null, SQLITE3_NULL);
        }
        $sIns->bindValue(':sj', (string)json_encode($summary), SQLITE3_TEXT);
        $sIns->execute();

        $db->exec('COMMIT');
        return [
            'success' => true,
            'already_settled' => false,
            'period_key' => $pk,
            'winner_faction_id' => $winnerId,
            'trophies_awarded' => $trophiesAwarded,
            'members_rewarded' => $awardedMembers,
        ];
    } catch (Throwable $e) {
        @$db->exec('ROLLBACK');
        return ['success' => false, 'error' => 'Gagal menutup periode mingguan.'];
    }
}

function autoSettlePreviousFactionWeek(SQLite3 $db): void {
    static $checkedPrevByDb = [];
    $dbId = spl_object_id($db);
    $prevPk = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->modify('-7 days')->format('o-\WW');
    if (($checkedPrevByDb[$dbId] ?? '') === $prevPk) {
        return;
    }
    $checkedPrevByDb[$dbId] = $prevPk;

    $chk = $db->prepare('SELECT 1 FROM faction_seasons WHERE period_key = :pk AND period_type = "weekly" LIMIT 1');
    $chk->bindValue(':pk', $prevPk, SQLITE3_TEXT);
    if ($chk->execute()->fetchArray(SQLITE3_NUM)) {
        return;
    }
    settleFactionPeriod($db, $prevPk, false);
}

function getFactionMiniBadgeHtml(SQLite3 $db, int $userId): string {
    $primary = getUserPrimaryFaction($db, $userId);
    if (!$primary) {
        return '';
    }
    $color = sanitizeSolidHexColor((string)$primary['accent_color'], '#2563eb');
    $code = htmlspecialchars((string)$primary['short_code'], ENT_QUOTES, 'UTF-8');
    $slug = urlencode((string)$primary['slug']);
    $rp = $GLOBALS['root_path'] ?? '';
    $emblem = getFactionEmblemSvg((string)$primary['emblem_key'], $color, 12);
    return '<a href="' . $rp . 'factions/' . $slug . '" class="pq-faction-tag" title="' . htmlspecialchars((string)$primary['name'], ENT_QUOTES, 'UTF-8') . '" style="display:inline-flex;align-items:center;gap:3px;padding:1px 6px;border-radius:999px;border:1px solid ' . $color . ';background:#ffffff;color:' . $color . ';font-size:.68rem;font-weight:700;text-decoration:none;line-height:1.2;">' . $emblem . '<span>' . $code . '</span></a>';
}
