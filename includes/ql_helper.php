<?php
/**
 * Quily Level (QL) & QLE (Experience) system helpers:
 * - Leveling curve (+4.5%/level up to QL 100, +8%/level above QL 100)
 * - 7-day Check-in streak & Member extra multiplier
 * - Beginner Quests (one-time) & Daily Quests + Daily Milestone chests
 * - Passive action QLE rewards & inline QL badge rendering
 */

function getQlTimezoneMap(): array {
    return [
        'UTC'           => ['tz' => 'UTC',           'code' => 'UTC',  'offset' => 'UTC+0', 'name' => 'UTC (Internasional)', 'is_id' => false, 'step_idx' => -1],
        'Asia/Jakarta'  => ['tz' => 'Asia/Jakarta',  'code' => 'WIB',  'offset' => 'UTC+7', 'name' => 'WIB (Waktu Indonesia Barat)', 'is_id' => true, 'step_idx' => 0],
        'Asia/Makassar' => ['tz' => 'Asia/Makassar', 'code' => 'WITA', 'offset' => 'UTC+8', 'name' => 'WITA (+1 jam dari WIB)', 'is_id' => true, 'step_idx' => 1],
        'Asia/Jayapura' => ['tz' => 'Asia/Jayapura', 'code' => 'WIT',  'offset' => 'UTC+9', 'name' => 'WIT (+1 jam dari WITA)', 'is_id' => true, 'step_idx' => 2],
    ];
}

function getQlWeekdayNames(): array {
    return [
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
        7 => 'Minggu',
    ];
}

function normalizeQlTimezoneKey(string $input): string {
    $raw = trim($input);
    if ($raw === '') return '';
    $upper = strtoupper($raw);
    $aliases = [
        'UTC' => 'UTC',
        'WIB' => 'Asia/Jakarta',
        'ASIA/JAKARTA' => 'Asia/Jakarta',
        'WITA' => 'Asia/Makassar',
        'ASIA/MAKASSAR' => 'Asia/Makassar',
        'WIT' => 'Asia/Jayapura',
        'ASIA/JAYAPURA' => 'Asia/Jayapura',
    ];
    return $aliases[$upper] ?? '';
}

function detectClientQlGeoTimezone(): array {
    $cc = function_exists('getClientCountryCode') ? strtoupper(trim((string)getClientCountryCode())) : 'ID';
    $cfTz = trim((string)($_SERVER['HTTP_CF_TIMEZONE'] ?? ''));

    if ($cc !== '' && $cc !== 'ID') {
        return ['timezone' => 'UTC', 'country' => $cc];
    }

    if ($cfTz === 'Asia/Makassar' || $cfTz === 'Asia/Jayapura' || $cfTz === 'Asia/Jakarta') {
        return ['timezone' => $cfTz, 'country' => 'ID'];
    }

    $ip = function_exists('getClientIp') ? getClientIp() : '';
    if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['pq_ql_geo'][$ip])) {
            $cached = $_SESSION['pq_ql_geo'][$ip];
            if (is_array($cached) && !empty($cached['timezone']) && (time() - (int)($cached['ts'] ?? 0)) < 3600) {
                return ['timezone' => (string)$cached['timezone'], 'country' => (string)($cached['country'] ?? 'ID')];
            }
        }
        $url = 'http://ip-api.com/json/' . rawurlencode($ip) . '?fields=status,countryCode,timezone';
        $raw = false;
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 1,
                CURLOPT_TIMEOUT => 2,
                CURLOPT_USERAGENT => 'PostquilyQLGeo/1.0',
            ]);
            $raw = curl_exec($ch);
            curl_close($ch);
        }
        if (is_string($raw) && $raw !== '') {
            $data = json_decode($raw, true);
            $apiCc = strtoupper(trim((string)($data['countryCode'] ?? '')));
            $apiTz = trim((string)($data['timezone'] ?? ''));
            if ($apiCc !== '' && $apiCc !== 'ID') {
                $res = ['timezone' => 'UTC', 'country' => $apiCc];
                if (session_status() === PHP_SESSION_ACTIVE) {
                    $_SESSION['pq_ql_geo'][$ip] = $res + ['ts' => time()];
                }
                return $res;
            }
            if ($apiCc === 'ID') {
                $idTz = ($apiTz === 'Asia/Makassar' || $apiTz === 'Asia/Jayapura') ? $apiTz : 'Asia/Jakarta';
                $res = ['timezone' => $idTz, 'country' => 'ID'];
                if (session_status() === PHP_SESSION_ACTIVE) {
                    $_SESSION['pq_ql_geo'][$ip] = $res + ['ts' => time()];
                }
                return $res;
            }
        }
    }

    return ['timezone' => 'Asia/Jakarta', 'country' => ($cc ?: 'ID')];
}

function getUserQlTimezoneId(?SQLite3 $db = null, int $userId = 0): string {
    if ($userId <= 0 || !($db instanceof SQLite3)) {
        if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['guest_ql_tz'])) {
            $norm = normalizeQlTimezoneKey((string)$_SESSION['guest_ql_tz']);
            if ($norm !== '') return $norm;
        }
        $geo = detectClientQlGeoTimezone();
        $tzId = normalizeQlTimezoneKey($geo['timezone']) ?: 'Asia/Jakarta';
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['guest_ql_tz'] = $tzId;
        }
        return $tzId;
    }

    $stmt = $db->prepare("SELECT ql_timezone, ql_tz_locked FROM users WHERE id = :id LIMIT 1");
    $stmt->bindValue(':id', $userId, SQLITE3_INTEGER);
    $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    if ($row) {
        $lockedTz = normalizeQlTimezoneKey((string)($row['ql_timezone'] ?? ''));
        if ((int)($row['ql_tz_locked'] ?? 0) === 1 && $lockedTz !== '') {
            return $lockedTz;
        }
    }

    // First-time strict lock based on initial IP
    $geo = detectClientQlGeoTimezone();
    $initialTz = normalizeQlTimezoneKey($geo['timezone']) ?: 'Asia/Jakarta';
    $initialCc = strtoupper(trim((string)($geo['country'] ?? 'ID')));

    $up = $db->prepare("
        UPDATE users
        SET ql_timezone = :tz, ql_tz_locked = 1, ql_initial_country = :cc
        WHERE id = :id AND (ql_tz_locked = 0 OR ql_tz_locked IS NULL OR ql_timezone = '' OR ql_timezone IS NULL)
    ");
    if ($up) {
        $up->bindValue(':tz', $initialTz, SQLITE3_TEXT);
        $up->bindValue(':cc', $initialCc, SQLITE3_TEXT);
        $up->bindValue(':id', $userId, SQLITE3_INTEGER);
        $up->execute();
    }

    $reStmt = $db->prepare("SELECT ql_timezone FROM users WHERE id = :id LIMIT 1");
    $reStmt->bindValue(':id', $userId, SQLITE3_INTEGER);
    $reRow = $reStmt->execute()->fetchArray(SQLITE3_ASSOC);
    $finalTz = normalizeQlTimezoneKey((string)($reRow['ql_timezone'] ?? ''));
    return $finalTz !== '' ? $finalTz : $initialTz;
}

function getQlTimezone(?SQLite3 $db = null, int $userId = 0): DateTimeZone {
    return new DateTimeZone(getUserQlTimezoneId($db, $userId));
}

function getQlTodayDate(?SQLite3 $db = null, int $userId = 0): string {
    return (new DateTimeImmutable('now', getQlTimezone($db, $userId)))->format('Y-m-d');
}

function getQlYesterdayDate(?SQLite3 $db = null, int $userId = 0): string {
    return (new DateTimeImmutable('yesterday', getQlTimezone($db, $userId)))->format('Y-m-d');
}

function isQlAdminBypassUser(SQLite3 $db, int $userId): bool {
    if ($userId <= 0) return false;
    $stmt = $db->prepare("SELECT role, is_active FROM users WHERE id = :id LIMIT 1");
    $stmt->bindValue(':id', $userId, SQLITE3_INTEGER);
    $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    if (!$row || (int)($row['is_active'] ?? 1) !== 1) {
        return false;
    }
    $role = strtolower(trim((string)($row['role'] ?? '')));
    // Strictly Admin & Developer badges ONLY ('admin' / 'superadmin' / 'developer').
    return in_array($role, ['admin', 'superadmin', 'developer'], true);
}

function hasUserCheckedInDate(SQLite3 $db, int $userId, string $dateStr): bool {
    if ($userId <= 0 || $dateStr === '') return false;
    $stmt = $db->prepare("SELECT id FROM ql_checkin_logs WHERE user_id = :uid AND checkin_date = :dt LIMIT 1");
    $stmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $stmt->bindValue(':dt', $dateStr, SQLITE3_TEXT);
    if ($stmt->execute()->fetchArray(SQLITE3_ASSOC)) {
        return true;
    }
    $uStmt = $db->prepare("SELECT last_checkin_date FROM users WHERE id = :id LIMIT 1");
    $uStmt->bindValue(':id', $userId, SQLITE3_INTEGER);
    $uRow = $uStmt->execute()->fetchArray(SQLITE3_ASSOC);
    return ((string)($uRow['last_checkin_date'] ?? '') === $dateStr);
}

function getQlTimezoneSwitchInfo(SQLite3 $db, int $userId): array {
    $map = getQlTimezoneMap();
    $tzId = getUserQlTimezoneId($db, $userId);
    $meta = $map[$tzId] ?? $map['Asia/Jakarta'];
    $tzObj = new DateTimeZone($meta['tz']);
    $now = new DateTimeImmutable('now', $tzObj);
    $today = $now->format('Y-m-d');
    $weekdayNum = (int)$now->format('N'); // 1=Senin .. 7=Minggu
    $weekdays = getQlWeekdayNames();
    $weekdayName = $weekdays[$weekdayNum] ?? 'Senin';

    $checkedInToday = ($userId > 0) ? hasUserCheckedInDate($db, $userId, $today) : false;
    $isAdminBypass = ($userId > 0) ? isQlAdminBypassUser($db, $userId) : false;
    $canSwitch = ($userId > 0) && ($isAdminBypass || ($weekdayNum === 1 && !$checkedInToday));

    $lockReason = '';
    if ($userId <= 0) {
        $lockReason = 'Login terlebih dahulu untuk mengatur zona waktu QL.';
    } elseif (!$isAdminBypass) {
        if ($weekdayNum !== 1) {
            $lockReason = 'Ganti UTC / WIB / WITA / WIT hanya bisa pada hari Senin sebelum check-in (sekarang ' . $weekdayName . ', tunggu hari Senin).';
        } elseif ($checkedInToday) {
            $lockReason = 'Kamu sudah check-in hari Senin ini. Pergantian zona waktu dibuka kembali Senin depan sebelum check-in.';
        }
    }

    return [
        'current_tz' => $meta['tz'],
        'current_code' => $meta['code'],
        'current_offset' => $meta['offset'],
        'current_name' => $meta['name'],
        'is_indonesia' => (bool)$meta['is_id'],
        'step_idx' => (int)$meta['step_idx'],
        'today_date' => $today,
        'local_time' => $now->format('d M Y H:i'),
        'weekday_num' => $weekdayNum,
        'weekday_name' => $weekdayName,
        'checked_in_today' => $checkedInToday,
        'is_admin_bypass' => $isAdminBypass,
        'can_switch' => $canSwitch,
        'lock_reason' => $lockReason,
    ];
}

function changeUserQlTimezone(SQLite3 $db, int $userId, string $targetTzInput = '', string $shiftHour = ''): array {
    if ($userId <= 0) {
        return ['success' => false, 'http' => 401, 'error' => 'Login diperlukan untuk mengganti zona waktu.'];
    }
    $info = getQlTimezoneSwitchInfo($db, $userId);
    if (!$info['can_switch']) {
        return ['success' => false, 'http' => 403, 'error' => $info['lock_reason'], 'tz_info' => $info];
    }

    $indoLadder = ['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura'];
    $targetTz = '';

    $shiftHour = trim($shiftHour);
    if ($shiftHour === '+1' || $shiftHour === '1' || $shiftHour === '-1') {
        $curIdx = array_search($info['current_tz'], $indoLadder, true);
        if ($curIdx === false) {
            return ['success' => false, 'http' => 400, 'error' => 'Tombol +1 / -1 jam hanya untuk area Indonesia (WIB / WITA / WIT). Pilih WIB terlebih dahulu.'];
        }
        $delta = ($shiftHour === '-1') ? -1 : 1;
        $nextIdx = $curIdx + $delta;
        if ($nextIdx < 0) {
            return ['success' => false, 'http' => 400, 'error' => 'Sudah berada di zona paling barat Indonesia (WIB).'];
        }
        if ($nextIdx >= count($indoLadder)) {
            return ['success' => false, 'http' => 400, 'error' => 'Sudah berada di zona paling timur Indonesia (WIT).'];
        }
        $targetTz = $indoLadder[$nextIdx];
    } else {
        $targetTz = normalizeQlTimezoneKey($targetTzInput);
        if ($targetTz === '') {
            return ['success' => false, 'http' => 400, 'error' => 'Zona waktu tujuan tidak valid.'];
        }
    }

    $up = $db->prepare("UPDATE users SET ql_timezone = :tz, ql_tz_locked = 1 WHERE id = :id");
    $up->bindValue(':tz', $targetTz, SQLITE3_TEXT);
    $up->bindValue(':id', $userId, SQLITE3_INTEGER);
    $up->execute();

    $newInfo = getQlTimezoneSwitchInfo($db, $userId);
    return [
        'success' => true,
        'http' => 200,
        'tz_info' => $newInfo,
        'overview' => getCheckinOverview($db, $userId),
    ];
}

function getQleForNextLevel(int $level): int {
    $lvl = max(1, $level);
    $raw = $lvl <= 100
        ? 1000 * pow(1.045, $lvl - 1)
        : 1000 * pow(1.045, 99) * pow(1.08, $lvl - 100);
    if (!is_finite($raw) || $raw >= (float)PHP_INT_MAX) {
        return PHP_INT_MAX;
    }
    return (int)round($raw);
}

function getTotalQleForLevel(int $level): int {
    $target = max(1, min(999, $level));
    $total = 0;
    for ($lvl = 1; $lvl < $target; $lvl++) {
        $step = getQleForNextLevel($lvl);
        if ($step >= PHP_INT_MAX - $total) {
            return PHP_INT_MAX;
        }
        $total += $step;
    }
    return $total;
}

function calculateQlProgress(int $totalQle): array {
    $totalQle = max(0, $totalQle);
    $remaining = $totalQle;
    $level = 1;
    $req = getQleForNextLevel($level);
    while ($remaining >= $req && $level < 999) {
        $remaining -= $req;
        $level++;
        $req = getQleForNextLevel($level);
    }
    $pct = $req > 0 ? min(100, round(($remaining / $req) * 100, 1)) : 0;
    return [
        'level' => $level,
        'total_qle' => $totalQle,
        'current_qle' => $remaining,
        'next_level_qle' => $req,
        'progress_pct' => $pct,
    ];
}

function getQlTierClass(int $qlLevel): string {
    if ($qlLevel >= 100) return 'ql-tier-mythic';
    if ($qlLevel >= 50) return 'ql-tier-gold';
    if ($qlLevel >= 25) return 'ql-tier-epic';
    if ($qlLevel >= 10) return 'ql-tier-rare';
    return 'ql-tier-base';
}

function getQlBadgeHtml(int $qlLevel): string {
    $lvl = max(1, $qlLevel);
    $tierClass = getQlTierClass($lvl);
    $title = 'Quily Level ' . $lvl;
    return '<span class="ql-inline-badge ' . $tierClass . '" title="' . $title . '" aria-label="' . $title . '">QL ' . $lvl . '</span>';
}

function getQlOriginalIconSvg(int $size = 20, string $variant = 'coin'): string {
    $s = max(12, $size);
    $oct = 'M8.2 2h7.6L22 8.2v7.6L15.8 22H8.2L2 15.8V8.2L8.2 2z';
    if ($variant === 'nav') {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" aria-hidden="true" style="flex-shrink:0;vertical-align:middle;">'
            . '<path d="' . $oct . '" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round"/>'
            . '<circle cx="8.9" cy="11.3" r="2.8" fill="none" stroke="currentColor" stroke-width="1.85"/>'
            . '<path d="M10.1 12.6l2.1 2.5" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round"/>'
            . '<path d="M14.5 8.4v6.1h3.5" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round"/>'
            . '</svg>';
    }
    if ($variant === 'nav-active') {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" aria-hidden="true" style="flex-shrink:0;vertical-align:middle;">'
            . '<path d="' . $oct . '" fill="currentColor"/>'
            . '<circle cx="8.9" cy="11.3" r="2.8" fill="none" stroke="#ffffff" stroke-width="1.95"/>'
            . '<path d="M10.1 12.6l2.1 2.5" fill="none" stroke="#ffffff" stroke-width="1.95" stroke-linecap="round"/>'
            . '<path d="M14.5 8.4v6.1h3.5" fill="none" stroke="#ffffff" stroke-width="1.95" stroke-linecap="round" stroke-linejoin="round"/>'
            . '</svg>';
    }
    return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" aria-hidden="true" style="flex-shrink:0;vertical-align:middle;">'
        . '<path d="' . $oct . '" fill="#ea580c"/>'
        . '<path d="M8.8 3.5h6.4l5.3 5.3v6.4l-5.3 5.3H8.8l-5.3-5.3V8.8l5.3-5.3z" fill="#f59e0b"/>'
        . '<path d="M8.8 3.5h6.4l5.3 5.3v3.1H3.5V8.8l5.3-5.3z" fill="#fde047" opacity="0.82"/>'
        . '<circle cx="8.9" cy="11.3" r="2.85" fill="none" stroke="#ffffff" stroke-width="2.15"/>'
        . '<path d="M10.1 12.6l2.2 2.6" fill="none" stroke="#ffffff" stroke-width="2.15" stroke-linecap="round"/>'
        . '<path d="M14.6 8.3v6.2h3.7" fill="none" stroke="#ffffff" stroke-width="2.15" stroke-linecap="round" stroke-linejoin="round"/>'
        . '</svg>';
}

function getQlDiamondSvg(int $size = 13, string $color = 'purple'): string {
    $s = max(10, $size);
    $palettes = [
        'blue'   => ['body' => '#0d6efd', 'top' => '#3b82f6', 'hi' => '#bfdbfe', 'side' => '#1d4ed8'],
        'purple' => ['body' => '#7c3aed', 'top' => '#a78bfa', 'hi' => '#ddd6fe', 'side' => '#6d28d9'],
        'yellow' => ['body' => '#eab308', 'top' => '#facc15', 'hi' => '#fef08a', 'side' => '#ca8a04'],
    ];
    $p = $palettes[$color] ?? $palettes['purple'];
    return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" aria-hidden="true" style="flex-shrink:0;vertical-align:middle;">'
        . '<polygon points="6,3 18,3 23,9.5 12,21.5 1,9.5" fill="' . $p['body'] . '"/>'
        . '<polygon points="6,3 18,3 23,9.5 1,9.5" fill="' . $p['top'] . '"/>'
        . '<polygon points="8.8,3 15.2,3 16.6,9.5 7.4,9.5" fill="' . $p['hi'] . '" opacity="0.78"/>'
        . '<polygon points="7.4,9.5 16.6,9.5 12,21.5" fill="' . $p['side'] . '" opacity="0.45"/>'
        . '</svg>';
}

function getUserQlBonusInfo(SQLite3 $db, int $userId): array {
    $tier = function_exists('getUserMembershipTier') ? getUserMembershipTier($db, $userId) : 'free';
    // Cumulative QL bonus tiers:
    // Basic = +10%, Medium = Basic (+10%) + Medium (+35%) = +45%, Super = Basic (+10%) + Medium (+35%) + Super (+60%) = +105%
    $map = [
        'free'   => ['tier' => 'free',   'label' => 'Free',   'multiplier' => 1.00, 'extra_pct' => 0,   'own_pct' => 0,  'inherited_pct' => 0],
        'basic'  => ['tier' => 'basic',  'label' => 'Basic',  'multiplier' => 1.10, 'extra_pct' => 10,  'own_pct' => 10, 'inherited_pct' => 0],
        'medium' => ['tier' => 'medium', 'label' => 'Medium', 'multiplier' => 1.45, 'extra_pct' => 45,  'own_pct' => 35, 'inherited_pct' => 10],
        'super'  => ['tier' => 'super',  'label' => 'Super',  'multiplier' => 2.05, 'extra_pct' => 105, 'own_pct' => 60, 'inherited_pct' => 45],
    ];
    return $map[$tier] ?? $map['free'];
}

function computeMemberQleParts(int $baseQle, int $extraPct): array {
    $base = max(0, $baseQle);
    $bonus = $extraPct > 0 ? (int)round(($base * $extraPct) / 100) : 0;
    return [
        'base' => $base,
        'bonus' => $bonus,
        'total' => $base + $bonus,
    ];
}

function getUserQlStatus(SQLite3 $db, int $userId): array {
    if ($userId <= 0) {
        return calculateQlProgress(0) + [
            'user_id' => 0,
            'checkin_streak' => 0,
            'last_checkin_date' => '',
            'bonus' => ['tier' => 'free', 'label' => 'Free', 'multiplier' => 1.0, 'extra_pct' => 0],
        ];
    }
    $stmt = $db->prepare("SELECT qle, ql_level, checkin_streak, last_checkin_date FROM users WHERE id = :id LIMIT 1");
    $stmt->bindValue(':id', $userId, SQLITE3_INTEGER);
    $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC) ?: [];
    $progress = calculateQlProgress((int)($row['qle'] ?? 0));
    if ((int)($row['ql_level'] ?? 1) !== $progress['level']) {
        $u = $db->prepare("UPDATE users SET ql_level = :lvl WHERE id = :id");
        $u->bindValue(':lvl', $progress['level'], SQLITE3_INTEGER);
        $u->bindValue(':id', $userId, SQLITE3_INTEGER);
        $u->execute();
    }
    return $progress + [
        'user_id' => $userId,
        'checkin_streak' => (int)($row['checkin_streak'] ?? 0),
        'last_checkin_date' => (string)($row['last_checkin_date'] ?? ''),
        'timezone' => getUserQlTimezoneId($db, $userId),
        'bonus' => getUserQlBonusInfo($db, $userId),
    ];
}

function awardUserQle(SQLite3 $db, int $userId, int $baseQle, string $source, string $note = '', bool $applyMultiplier = true, bool $useOwnTransaction = true): array {
    if ($userId <= 0 || $baseQle <= 0) {
        return ['awarded' => 0, 'base' => 0, 'bonus' => 0, 'leveled_up' => false, 'status' => getUserQlStatus($db, $userId)];
    }

    $bonusInfo = getUserQlBonusInfo($db, $userId);
    $parts = computeMemberQleParts($baseQle, $applyMultiplier ? (int)$bonusInfo['extra_pct'] : 0);
    $totalDelta = $parts['total'];

    if ($useOwnTransaction) {
        $db->exec('BEGIN IMMEDIATE');
    }
    try {
        $curStmt = $db->prepare("SELECT qle, ql_level FROM users WHERE id = :id LIMIT 1");
        $curStmt->bindValue(':id', $userId, SQLITE3_INTEGER);
        $curRow = $curStmt->execute()->fetchArray(SQLITE3_ASSOC);
        $oldQle = (int)($curRow['qle'] ?? 0);
        $oldLvl = max(1, (int)($curRow['ql_level'] ?? 1));
        $newQle = $oldQle + $totalDelta;
        $progress = calculateQlProgress($newQle);

        $upStmt = $db->prepare("UPDATE users SET qle = :qle, ql_level = :lvl WHERE id = :id");
        $upStmt->bindValue(':qle', $newQle, SQLITE3_INTEGER);
        $upStmt->bindValue(':lvl', $progress['level'], SQLITE3_INTEGER);
        $upStmt->bindValue(':id', $userId, SQLITE3_INTEGER);
        $upStmt->execute();

        $logStmt = $db->prepare("INSERT INTO ql_xp_logs (user_id, source, delta_qle, note) VALUES (:uid, :src, :delta, :note)");
        $logStmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
        $logStmt->bindValue(':src', $source, SQLITE3_TEXT);
        $logStmt->bindValue(':delta', $totalDelta, SQLITE3_INTEGER);
        $logStmt->bindValue(':note', $note, SQLITE3_TEXT);
        $logStmt->execute();

        $today = getQlTodayDate($db, $userId);
        $dpStmt = $db->prepare("
            INSERT INTO ql_daily_progress (user_id, date_key, daily_earned_qle)
            VALUES (:uid, :dt, :delta)
            ON CONFLICT(user_id, date_key) DO UPDATE SET daily_earned_qle = daily_earned_qle + :delta
        ");
        $dpStmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
        $dpStmt->bindValue(':dt', $today, SQLITE3_TEXT);
        $dpStmt->bindValue(':delta', $totalDelta, SQLITE3_INTEGER);
        $dpStmt->execute();

        if ($useOwnTransaction) {
            $db->exec('COMMIT');
        }

        return [
            'awarded' => $totalDelta,
            'base' => $parts['base'],
            'bonus' => $parts['bonus'],
            'leveled_up' => $progress['level'] > $oldLvl,
            'old_level' => $oldLvl,
            'new_level' => $progress['level'],
            'status' => getUserQlStatus($db, $userId),
        ];
    } catch (Throwable $e) {
        if ($useOwnTransaction) {
            @$db->exec('ROLLBACK');
        }
        throw $e;
    }
}

function getQlDailyProgressRow(SQLite3 $db, int $userId, ?string $dateKey = null): array {
    $dt = $dateKey ?: getQlTodayDate($db, $userId);
    $stmt = $db->prepare("SELECT * FROM ql_daily_progress WHERE user_id = :uid AND date_key = :dt LIMIT 1");
    $stmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $stmt->bindValue(':dt', $dt, SQLITE3_TEXT);
    $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    return $row ?: [
        'user_id' => $userId,
        'date_key' => $dt,
        'posts_count' => 0,
        'comments_count' => 0,
        'likes_given_count' => 0,
        'chat_msgs_count' => 0,
        'dm_msgs_count' => 0,
        'daily_earned_qle' => 0,
    ];
}

function recordUserQlAction(SQLite3 $db, int $userId, string $action): array {
    if ($userId <= 0) return ['awarded' => 0];
    $rules = [
        'post'    => ['col' => 'posts_count',       'base_qle' => 25, 'cap' => 5],
        'comment' => ['col' => 'comments_count',    'base_qle' => 15, 'cap' => 10],
        'like'    => ['col' => 'likes_given_count', 'base_qle' => 10, 'cap' => 10],
        'chat'    => ['col' => 'chat_msgs_count',   'base_qle' => 10, 'cap' => 15],
        'dm'      => ['col' => 'dm_msgs_count',     'base_qle' => 10, 'cap' => 10],
    ];
    if (!isset($rules[$action])) return ['awarded' => 0];

    $rule = $rules[$action];
    $col = $rule['col'];
    $today = getQlTodayDate($db, $userId);

    $row = getQlDailyProgressRow($db, $userId, $today);
    $currentCount = (int)($row[$col] ?? 0);

    $sql = "
        INSERT INTO ql_daily_progress (user_id, date_key, $col)
        VALUES (:uid, :dt, 1)
        ON CONFLICT(user_id, date_key) DO UPDATE SET $col = $col + 1
    ";
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $stmt->bindValue(':dt', $today, SQLITE3_TEXT);
    $stmt->execute();

    if (in_array($action, ['post', 'comment', 'like', 'chat'], true) && function_exists('awardFactionFcp')) {
        awardFactionFcp($db, $userId, $action, null, '', 'Aktivitas ' . $action);
    }

    if ($currentCount < $rule['cap']) {
        return awardUserQle($db, $userId, $rule['base_qle'], 'action_' . $action, 'Aktivitas ' . $action, true);
    }
    return ['awarded' => 0, 'status' => getUserQlStatus($db, $userId)];
}

function getCheckinRewardsTable(): array {
    return [
        1 => 30,
        2 => 40,
        3 => 50,
        4 => 60,
        5 => 70,
        6 => 100,
        7 => 150,
    ];
}

function getCheckinOverview(SQLite3 $db, int $userId): array {
    $status = getUserQlStatus($db, $userId);
    $tzInfo = getQlTimezoneSwitchInfo($db, $userId);
    $tz = new DateTimeZone($tzInfo['current_tz']);
    $now = new DateTimeImmutable('now', $tz);
    $today = $now->format('Y-m-d');
    $todayWeekday = (int)$now->format('N'); // 1=Senin .. 7=Minggu
    $weekdays = getQlWeekdayNames();

    $mondayDt = $now->modify('-' . ($todayWeekday - 1) . ' days');
    $sundayDt = $mondayDt->modify('+6 days');
    $mondayDate = $mondayDt->format('Y-m-d');
    $sundayDate = $sundayDt->format('Y-m-d');

    $weekClaimed = [];
    if ($userId > 0) {
        $wStmt = $db->prepare("SELECT checkin_date FROM ql_checkin_logs WHERE user_id = :uid AND checkin_date >= :mon AND checkin_date <= :sun");
        $wStmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
        $wStmt->bindValue(':mon', $mondayDate, SQLITE3_TEXT);
        $wStmt->bindValue(':sun', $sundayDate, SQLITE3_TEXT);
        $wRes = $wStmt->execute();
        while ($wr = $wRes->fetchArray(SQLITE3_ASSOC)) {
            $weekClaimed[(string)$wr['checkin_date']] = true;
        }
    }

    $checkedInToday = ($userId > 0) && hasUserCheckedInDate($db, $userId, $today);
    $streak = max(0, (int)$status['checkin_streak']);
    $displayStreak = ($checkedInToday || ($status['last_checkin_date'] === $now->modify('-1 day')->format('Y-m-d'))) ? $streak : 0;

    $extraPct = (int)$status['bonus']['extra_pct'];
    $previewPct = $extraPct > 0 ? $extraPct : 10;
    $days = [];
    foreach (getCheckinRewardsTable() as $dayNum => $baseQle) {
        $bonus = (int)round(($baseQle * $previewPct) / 100);
        $basicBonus = (int)round(($baseQle * 10) / 100);
        $mediumBonus = (int)round(($baseQle * 35) / 100);
        $superBonus = (int)round(($baseQle * 60) / 100);
        $dayDate = $mondayDt->modify('+' . ($dayNum - 1) . ' days')->format('Y-m-d');
        $isClaimed = !empty($weekClaimed[$dayDate]) || ($dayDate === $today && $checkedInToday);

        if ($isClaimed) {
            $state = 'claimed';
        } elseif ($dayNum === $todayWeekday) {
            $state = 'today';
        } elseif ($dayNum < $todayWeekday) {
            $state = 'missed';
        } else {
            $state = 'upcoming';
        }

        $days[] = [
            'day' => $dayNum,
            'weekday_name' => $weekdays[$dayNum] ?? ('Hari ' . $dayNum),
            'date' => $dayDate,
            'base_qle' => $baseQle,
            'member_bonus_qle' => $bonus,
            'basic_bonus_qle' => $basicBonus,
            'medium_bonus_qle' => $mediumBonus,
            'super_bonus_qle' => $superBonus,
            'state' => $state,
        ];
    }

    return [
        'status' => $status,
        'tz_info' => $tzInfo,
        'today' => $today,
        'today_weekday' => $todayWeekday,
        'today_weekday_name' => $weekdays[$todayWeekday] ?? 'Senin',
        'checked_in_today' => $checkedInToday,
        'streak_days' => $displayStreak,
        'cycle_day' => $todayWeekday,
        'is_member_preview' => ($extraPct === 0),
        'days' => $days,
    ];
}

function performDailyCheckin(SQLite3 $db, int $userId): array {
    if ($userId <= 0) {
        return ['success' => false, 'http' => 401, 'error' => 'Login diperlukan untuk check-in.'];
    }
    $tz = getQlTimezone($db, $userId);
    $now = new DateTimeImmutable('now', $tz);
    $today = $now->format('Y-m-d');
    $yesterday = $now->modify('-1 day')->format('Y-m-d');
    $weekdayNum = (int)$now->format('N'); // 1=Senin .. 7=Minggu
    $weekdays = getQlWeekdayNames();
    $rewards = getCheckinRewardsTable();

    $db->exec('BEGIN IMMEDIATE');
    try {
        $dupStmt = $db->prepare("SELECT id FROM ql_checkin_logs WHERE user_id = :uid AND checkin_date = :dt LIMIT 1");
        $dupStmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
        $dupStmt->bindValue(':dt', $today, SQLITE3_TEXT);
        if ($dupStmt->execute()->fetchArray(SQLITE3_ASSOC)) {
            $db->exec('ROLLBACK');
            return ['success' => false, 'http' => 409, 'error' => 'Kamu sudah check-in hari ini. Kembali lagi besok!'];
        }

        $uStmt = $db->prepare("SELECT checkin_streak, last_checkin_date FROM users WHERE id = :id LIMIT 1");
        $uStmt->bindValue(':id', $userId, SQLITE3_INTEGER);
        $uRow = $uStmt->execute()->fetchArray(SQLITE3_ASSOC);
        if (!$uRow) {
            $db->exec('ROLLBACK');
            return ['success' => false, 'http' => 404, 'error' => 'Akun tidak ditemukan.'];
        }

        $oldStreak = max(0, (int)($uRow['checkin_streak'] ?? 0));
        $lastDate = (string)($uRow['last_checkin_date'] ?? '');
        $newStreak = ($lastDate === $yesterday && $oldStreak > 0) ? ($oldStreak + 1) : 1;
        $cycleDay = $weekdayNum;
        $baseQle = $rewards[$cycleDay] ?? 30;

        $bonusInfo = getUserQlBonusInfo($db, $userId);
        $parts = computeMemberQleParts($baseQle, (int)$bonusInfo['extra_pct']);

        $logStmt = $db->prepare("
            INSERT INTO ql_checkin_logs (user_id, checkin_date, streak_day, base_qle, bonus_qle, total_qle)
            VALUES (:uid, :dt, :day, :base, :bonus, :tot)
        ");
        $logStmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
        $logStmt->bindValue(':dt', $today, SQLITE3_TEXT);
        $logStmt->bindValue(':day', $cycleDay, SQLITE3_INTEGER);
        $logStmt->bindValue(':base', $parts['base'], SQLITE3_INTEGER);
        $logStmt->bindValue(':bonus', $parts['bonus'], SQLITE3_INTEGER);
        $logStmt->bindValue(':tot', $parts['total'], SQLITE3_INTEGER);
        $logStmt->execute();

        $upUser = $db->prepare("UPDATE users SET checkin_streak = :st, last_checkin_date = :dt WHERE id = :id");
        $upUser->bindValue(':st', $newStreak, SQLITE3_INTEGER);
        $upUser->bindValue(':dt', $today, SQLITE3_TEXT);
        $upUser->bindValue(':id', $userId, SQLITE3_INTEGER);
        $upUser->execute();

        $award = awardUserQle($db, $userId, $baseQle, 'checkin', "Check-in hari ke-$cycleDay (streak $newStreak)", true, false);
        $db->exec('COMMIT');

        if (function_exists('awardFactionFcp')) {
            awardFactionFcp($db, $userId, 'checkin', null, 'checkin_' . $today, "Check-in hari ke-$cycleDay");
        }

        return [
            'success' => true,
            'http' => 200,
            'streak_days' => $newStreak,
            'cycle_day' => $cycleDay,
            'awarded_qle' => $award['awarded'],
            'base_qle' => $award['base'],
            'bonus_qle' => $award['bonus'],
            'leveled_up' => $award['leveled_up'],
            'new_level' => $award['new_level'],
            'overview' => getCheckinOverview($db, $userId),
        ];
    } catch (Throwable $e) {
        @$db->exec('ROLLBACK');
        return ['success' => false, 'http' => 500, 'error' => 'Gagal memproses check-in.'];
    }
}

function getClaimedQuestMap(SQLite3 $db, int $userId, string $periodKey): array {
    $stmt = $db->prepare("SELECT quest_key FROM ql_quest_claims WHERE user_id = :uid AND period_key = :pk");
    $stmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $stmt->bindValue(':pk', $periodKey, SQLITE3_TEXT);
    $res = $stmt->execute();
    $map = [];
    while ($r = $res->fetchArray(SQLITE3_ASSOC)) {
        $map[$r['quest_key']] = true;
    }
    return $map;
}

function getBeginnerQuests(SQLite3 $db, ?SQLite3 $stikerDb, int $userId, string $rp = '../'): array {
    $claimed = getClaimedQuestMap($db, $userId, 'beginner');

    $uStmt = $db->prepare("SELECT username, avatar_url, bio FROM users WHERE id = :id LIMIT 1");
    $uStmt->bindValue(':id', $userId, SQLITE3_INTEGER);
    $uRow = $uStmt->execute()->fetchArray(SQLITE3_ASSOC) ?: [];

    $pCntStmt = $db->prepare('SELECT COUNT(*) FROM posts WHERE user_id = :uid');
    $pCntStmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $postCount = (int)$pCntStmt->execute()->fetchArray(SQLITE3_NUM)[0];

    $fCntStmt = $db->prepare('SELECT COUNT(*) FROM follows WHERE follower_id = :uid');
    $fCntStmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $followCount = (int)$fCntStmt->execute()->fetchArray(SQLITE3_NUM)[0];

    $stickerCount = 0;
    if ($stikerDb instanceof SQLite3) {
        $sCntStmt = $stikerDb->prepare('SELECT COUNT(*) FROM stickers WHERE user_id = :uid');
        $sCntStmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
        $stickerCount = (int)$sCntStmt->execute()->fetchArray(SQLITE3_NUM)[0];
    }

    $profileUrl = $rp . 'profile/' . urlencode((string)($uRow['username'] ?? ''));

    $defs = [
        [
            'key' => 'beg_avatar',
            'title' => 'Unggah foto profil',
            'desc' => 'Pasang foto profil agar akunmu mudah dikenali.',
            'reward_qle' => 50,
            'icon' => 'bi-person-bounding-box',
            'progress' => !empty(trim((string)($uRow['avatar_url'] ?? ''))) ? 1 : 0,
            'target' => 1,
            'go_url' => $profileUrl,
        ],
        [
            'key' => 'beg_bio',
            'title' => 'Lengkapi bio profil',
            'desc' => 'Ceritakan tentang dirimu di bio profil Postquily.',
            'reward_qle' => 50,
            'icon' => 'bi-card-text',
            'progress' => !empty(trim((string)($uRow['bio'] ?? ''))) ? 1 : 0,
            'target' => 1,
            'go_url' => $profileUrl,
        ],
        [
            'key' => 'beg_first_post',
            'title' => 'Buat dan terbitkan post pertama',
            'desc' => 'Bagikan postingan pertamamu ke beranda Postquily.',
            'reward_qle' => 80,
            'icon' => 'bi-pencil-square',
            'progress' => min(1, $postCount),
            'target' => 1,
            'go_url' => $rp . 'index.php',
        ],
        [
            'key' => 'beg_follow_3',
            'title' => 'Ikuti 3 pengguna baru',
            'desc' => 'Temukan dan ikuti minimal 3 pengguna di Explore.',
            'reward_qle' => 100,
            'icon' => 'bi-people-fill',
            'progress' => min(3, $followCount),
            'target' => 3,
            'go_url' => $rp . 'explore/',
        ],
        [
            'key' => 'beg_sticker',
            'title' => 'Buat stiker kustom pertama',
            'desc' => 'Unggah 1 stiker pribadimu untuk dipakai di Post, Chat, atau DM.',
            'reward_qle' => 100,
            'icon' => 'bi-gem',
            'progress' => min(1, $stickerCount),
            'target' => 1,
            'go_url' => $profileUrl,
        ],
    ];

    foreach ($defs as &$q) {
        $q['claimed'] = !empty($claimed[$q['key']]);
        $q['completed'] = ($q['progress'] >= $q['target']);
        $q['can_claim'] = ($q['completed'] && !$q['claimed']);
    }
    unset($q);
    return $defs;
}

function getDailyQuestsOverview(SQLite3 $db, int $userId, string $rp = '../'): array {
    $tzInfo = getQlTimezoneSwitchInfo($db, $userId);
    $today = $tzInfo['today_date'];
    $row = getQlDailyProgressRow($db, $userId, $today);
    $claimed = getClaimedQuestMap($db, $userId, $today);

    $quests = [
        [
            'key' => 'daily_post',
            'title' => 'Buat Postingan Harian',
            'desc' => 'Bagikan minimal 1 postingan baru hari ini.',
            'reward_qle' => 100,
            'icon' => 'bi-send-plus-fill',
            'progress' => min(1, (int)($row['posts_count'] ?? 0)),
            'target' => 1,
            'go_url' => $rp . 'index.php',
        ],
        [
            'key' => 'daily_comment',
            'title' => 'Aktif Berdiskusi',
            'desc' => 'Tulis minimal 3 komentar atau balasan hari ini.',
            'reward_qle' => 80,
            'icon' => 'bi-chat-dots-fill',
            'progress' => min(3, (int)($row['comments_count'] ?? 0)),
            'target' => 3,
            'go_url' => $rp . 'index.php',
        ],
        [
            'key' => 'daily_like',
            'title' => 'Dukung Kreator Lain',
            'desc' => 'Berikan minimal 5 Like pada postingan hari ini.',
            'reward_qle' => 60,
            'icon' => 'bi-heart-fill',
            'progress' => min(5, (int)($row['likes_given_count'] ?? 0)),
            'target' => 5,
            'go_url' => $rp . 'explore/',
        ],
        [
            'key' => 'daily_chat',
            'title' => 'Meramaikan Public Chat',
            'desc' => 'Kirim minimal 3 pesan di ruang Public Chat hari ini.',
            'reward_qle' => 80,
            'icon' => 'bi-chat-quote-fill',
            'progress' => min(3, (int)($row['chat_msgs_count'] ?? 0)),
            'target' => 3,
            'go_url' => $rp . 'chat/',
        ],
        [
            'key' => 'daily_dm',
            'title' => 'Sapa Teman via DM',
            'desc' => 'Kirim minimal 1 pesan langsung ke pengguna lain hari ini.',
            'reward_qle' => 60,
            'icon' => 'bi-envelope-fill',
            'progress' => min(1, (int)($row['dm_msgs_count'] ?? 0)),
            'target' => 1,
            'go_url' => $rp . 'dm/',
        ],
    ];

    $completedCount = 0;
    foreach ($quests as &$q) {
        $q['claimed'] = !empty($claimed[$q['key']]);
        $q['completed'] = ($q['progress'] >= $q['target']);
        $q['can_claim'] = ($q['completed'] && !$q['claimed']);
        if ($q['completed']) {
            $completedCount++;
        }
    }
    unset($q);

    $milestones = [
        [
            'key' => 'daily_ms_3',
            'threshold' => 3,
            'reward_qle' => 100,
            'claimed' => !empty($claimed['daily_ms_3']),
            'completed' => ($completedCount >= 3),
            'can_claim' => ($completedCount >= 3 && empty($claimed['daily_ms_3'])),
        ],
        [
            'key' => 'daily_ms_5',
            'threshold' => 5,
            'reward_qle' => 250,
            'claimed' => !empty($claimed['daily_ms_5']),
            'completed' => ($completedCount >= 5),
            'can_claim' => ($completedCount >= 5 && empty($claimed['daily_ms_5'])),
        ],
    ];

    return [
        'today' => $today,
        'tz_info' => $tzInfo,
        'completed_count' => $completedCount,
        'total_quests' => count($quests),
        'quests' => $quests,
        'milestones' => $milestones,
        'daily_earned_qle' => (int)($row['daily_earned_qle'] ?? 0),
        'status' => getUserQlStatus($db, $userId),
    ];
}

function claimQuestReward(SQLite3 $db, ?SQLite3 $stikerDb, int $userId, string $questKey): array {
    if ($userId <= 0) {
        return ['success' => false, 'http' => 401, 'error' => 'Login diperlukan.'];
    }
    $questKey = trim($questKey);
    $today = getQlTodayDate($db, $userId);
    $periodKey = '';
    $targetItem = null;

    foreach (getBeginnerQuests($db, $stikerDb, $userId) as $bq) {
        if ($bq['key'] === $questKey) {
            $targetItem = $bq;
            $periodKey = 'beginner';
            break;
        }
    }
    if (!$targetItem) {
        $daily = getDailyQuestsOverview($db, $userId);
        foreach ($daily['quests'] as $dq) {
            if ($dq['key'] === $questKey) {
                $targetItem = $dq;
                $periodKey = $today;
                break;
            }
        }
        if (!$targetItem) {
            foreach ($daily['milestones'] as $ms) {
                if ($ms['key'] === $questKey) {
                    $targetItem = $ms + ['title' => 'Milestone ' . $ms['threshold'] . ' Tugas Harian'];
                    $periodKey = $today;
                    break;
                }
            }
        }
    }

    if (!$targetItem) {
        return ['success' => false, 'http' => 404, 'error' => 'Quest tidak ditemukan.'];
    }
    if (empty($targetItem['completed'])) {
        return ['success' => false, 'http' => 400, 'error' => 'Selesaikan syarat quest ini terlebih dahulu.'];
    }

    $db->exec('BEGIN IMMEDIATE');
    try {
        $dup = $db->prepare("SELECT id FROM ql_quest_claims WHERE user_id = :uid AND quest_key = :qk AND period_key = :pk LIMIT 1");
        $dup->bindValue(':uid', $userId, SQLITE3_INTEGER);
        $dup->bindValue(':qk', $questKey, SQLITE3_TEXT);
        $dup->bindValue(':pk', $periodKey, SQLITE3_TEXT);
        if ($dup->execute()->fetchArray(SQLITE3_ASSOC)) {
            $db->exec('ROLLBACK');
            return ['success' => false, 'http' => 409, 'error' => 'Hadiah quest ini sudah diklaim.'];
        }

        $baseQle = (int)$targetItem['reward_qle'];
        $bonusInfo = getUserQlBonusInfo($db, $userId);
        $parts = computeMemberQleParts($baseQle, (int)$bonusInfo['extra_pct']);

        $ins = $db->prepare("
            INSERT INTO ql_quest_claims (user_id, quest_key, period_key, base_qle, bonus_qle, total_qle)
            VALUES (:uid, :qk, :pk, :base, :bonus, :tot)
        ");
        $ins->bindValue(':uid', $userId, SQLITE3_INTEGER);
        $ins->bindValue(':qk', $questKey, SQLITE3_TEXT);
        $ins->bindValue(':pk', $periodKey, SQLITE3_TEXT);
        $ins->bindValue(':base', $parts['base'], SQLITE3_INTEGER);
        $ins->bindValue(':bonus', $parts['bonus'], SQLITE3_INTEGER);
        $ins->bindValue(':tot', $parts['total'], SQLITE3_INTEGER);
        $ins->execute();

        $award = awardUserQle($db, $userId, $baseQle, 'quest_' . $questKey, (string)($targetItem['title'] ?? $questKey), true, false);
        $db->exec('COMMIT');

        if (function_exists('awardFactionFcp')) {
            awardFactionFcp($db, $userId, 'daily_quest', null, $questKey, 'Quest: ' . $questKey);
        }

        return [
            'success' => true,
            'http' => 200,
            'quest_key' => $questKey,
            'awarded_qle' => $award['awarded'],
            'base_qle' => $award['base'],
            'bonus_qle' => $award['bonus'],
            'leveled_up' => $award['leveled_up'],
            'new_level' => $award['new_level'],
            'status' => $award['status'],
        ];
    } catch (Throwable $e) {
        @$db->exec('ROLLBACK');
        return ['success' => false, 'http' => 500, 'error' => 'Gagal mengklaim hadiah quest.'];
    }
}

function renderQlTimezoneBoxHtml(array $tzInfo, bool $isLoggedIn): string {
    $isAdminBypass = !empty($tzInfo['is_admin_bypass']);
    if (!$isLoggedIn || !$isAdminBypass) {
        return '';
    }

    $code = htmlspecialchars((string)($tzInfo['current_code'] ?? 'WIB'));
    $offset = htmlspecialchars((string)($tzInfo['current_offset'] ?? 'UTC+7'));
    $curTz = (string)($tzInfo['current_tz'] ?? 'Asia/Jakarta');
    $weekdayName = htmlspecialchars((string)($tzInfo['weekday_name'] ?? 'Senin'));
    $weekdayNum = (int)($tzInfo['weekday_num'] ?? 1);
    $localTime = htmlspecialchars((string)($tzInfo['local_time'] ?? ''));
    $isIndo = !empty($tzInfo['is_indonesia']);

    $disMinus = ($isIndo && $curTz !== 'Asia/Jakarta') ? '' : 'disabled';
    $disPlus = ($isIndo && $curTz !== 'Asia/Jayapura') ? '' : 'disabled';
    $adminBadge = function_exists('getRoleBadgeSvg') ? getRoleBadgeSvg('admin', 15) : '';

    $wibClass = 'ql-tz-btn' . ($isIndo ? ' active' : '');
    $utcClass = 'ql-tz-btn' . (!$isIndo ? ' active' : '');

    $wibStyle = $isIndo
        ? 'background:#7c3aed;color:#ffffff;box-shadow:0 1px 2px rgba(124,58,237,.25);'
        : 'background:transparent;color:#475569;';
    $utcStyle = !$isIndo
        ? 'background:#7c3aed;color:#ffffff;box-shadow:0 1px 2px rgba(124,58,237,.25);'
        : 'background:transparent;color:#475569;';

    $minusStyle = $disMinus !== ''
        ? 'color:#cbd5e1;background:#f8fafc;cursor:not-allowed;'
        : 'color:#0f172a;background:#ffffff;cursor:pointer;';
    $plusStyle = $disPlus !== ''
        ? 'color:#cbd5e1;background:#f8fafc;cursor:not-allowed;'
        : 'color:#0f172a;background:#ffffff;cursor:pointer;';

    $html = '<style>
.ql-tz-btn{border:none;border-radius:6px;padding:4px 12px;font-size:.73rem;font-weight:700;cursor:pointer;transition:background .15s ease,color .15s ease,box-shadow .15s ease}
.ql-tz-btn.active{background:#7c3aed;color:#ffffff;box-shadow:0 1px 2px rgba(124,58,237,.25)}
.ql-tz-btn.active:hover{background:#6d28d9 !important;color:#ffffff !important}
.ql-tz-btn:not(.active):hover{background:#ede9fe !important;color:#6d28d9 !important}
</style>'
        . '<div class="ql-tz-admin-panel" style="background:#ffffff;border:1px solid #e2e8f0;border-radius:14px;padding:12px 14px;margin-bottom:14px;">'
        . '<div class="d-flex align-items-center justify-content-between flex-wrap gap-2" style="padding-bottom:9px;border-bottom:1px solid #f1f5f9;">'
        . '  <div class="d-flex align-items-center flex-wrap gap-2">'
        . '    <span class="d-inline-flex align-items-center gap-1" style="font-size:.69rem;letter-spacing:.06em;font-weight:800;color:#6d28d9;">' . $adminBadge . 'Zona Reset QL</span>'
        . '    <span style="color:#cbd5e1;">|</span>'
        . '    <span style="font-size:.78rem;font-weight:700;color:#0f172a;font-variant-numeric:tabular-nums;">' . $code . ' <span style="font-weight:500;color:#64748b;">(' . $offset . ')</span></span>'
        . '    <span style="font-size:.74rem;color:#64748b;font-variant-numeric:tabular-nums;">' . $weekdayName . ' (Hari ' . $weekdayNum . '/7) · ' . $localTime . '</span>'
        . '  </div>'
        . '  <span style="background:#f5f3ff;color:#6d28d9;border:1px solid #ddd6fe;border-radius:999px;padding:2px 9px;font-size:.68rem;font-weight:700;letter-spacing:.02em;">Admin Badges Only</span>'
        . '</div>'
        . '<div class="d-flex align-items-center justify-content-between flex-wrap gap-2" style="padding-top:10px;">'
        . '  <div class="d-inline-flex align-items-center" style="background:#f1f5f9;border:1px solid #e2e8f0;border-radius:9px;padding:3px;gap:3px;">'
        . '    <button type="button" class="' . $wibClass . '" style="' . $wibStyle . '" onclick="changeQlTimezone(\'Asia/Jakarta\', \'\')">WIB (ID)</button>'
        . '    <button type="button" class="' . $utcClass . '" style="' . $utcStyle . '" onclick="changeQlTimezone(\'UTC\', \'\')">UTC</button>'
        . '  </div>'
        . '  <div class="d-flex align-items-center gap-2">'
        . '    <span style="font-size:.71rem;font-weight:600;color:#64748b;">Shift WITA/WIT</span>'
        . '    <div class="d-inline-flex align-items-center" style="border:1px solid #cbd5e1;border-radius:9px;overflow:hidden;font-variant-numeric:tabular-nums;" title="Geser zona Indonesia: WIB / WITA (+1 jam) / WIT (+2 jam)">'
        . '      <button type="button" style="border:none;border-right:1px solid #e2e8f0;padding:4px 9px;font-size:.72rem;font-weight:700;' . $minusStyle . '" ' . $disMinus . ' onclick="changeQlTimezone(\'\', \'-1\')">-1j</button>'
        . '      <span style="padding:4px 10px;font-size:.72rem;font-weight:800;color:#0f172a;background:#f8fafc;">' . $code . '</span>'
        . '      <button type="button" style="border:none;border-left:1px solid #e2e8f0;padding:4px 9px;font-size:.72rem;font-weight:700;' . $plusStyle . '" ' . $disPlus . ' onclick="changeQlTimezone(\'\', \'+1\')">+1j</button>'
        . '    </div>'
        . '  </div>'
        . '</div>'
        . '</div>';

    $csrfTokenJson = function_exists('generateCsrfToken') ? json_encode(generateCsrfToken()) : '""';
    $nonceAttr = function_exists('cspNonce') ? ' nonce="' . htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') . '"' : '';
    $html .= '<script' . $nonceAttr . '>
if (typeof window.changeQlTimezone !== "function") {
    window.QL_TZ_CSRF_TOKEN = ' . $csrfTokenJson . ';
    window.changeQlTimezone = function(targetTz, shiftHour) {
        var token = window.QL_TZ_CSRF_TOKEN || (typeof QL_CSRF_TOKEN !== "undefined" ? QL_CSRF_TOKEN : (typeof QUEST_CSRF_TOKEN !== "undefined" ? QUEST_CSRF_TOKEN : ""));
        var fd = new FormData();
        fd.append("action", "set_ql_timezone");
        if (targetTz) fd.append("target_tz", targetTz);
        if (shiftHour) fd.append("shift_hour", shiftHour);
        fd.append("csrf_token", token);
        fetch("../api/ql.php", { method: "POST", body: fd, credentials: "same-origin" })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (!data.success) {
                    if (window.notyf) window.notyf.error(data.error || "Gagal mengganti zona waktu.");
                    else alert(data.error || "Gagal mengganti zona waktu.");
                    return;
                }
                var tzLabel = (data.tz_info && data.tz_info.current_code) ? data.tz_info.current_code : "baru";
                if (window.notyf) window.notyf.success("Zona waktu QL diubah ke " + tzLabel + ".");
                setTimeout(function() { window.location.reload(); }, 450);
            })
            .catch(function() {
                if (window.notyf) window.notyf.error("Koneksi gagal saat mengganti zona waktu.");
            });
    };
}
</script>';

    return $html;
}
