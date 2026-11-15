<?php
/**
 * Entry facade for Postquily shared helpers and domain services.
 */

require_once __DIR__ . '/laman_bridge.php';
require_once __DIR__ . '/ql_helper.php';

require_once __DIR__ . '/services/UserTierService.php';
require_once __DIR__ . '/services/TierFeaturesService.php';
require_once __DIR__ . '/services/MediaService.php';
require_once __DIR__ . '/services/ModerationService.php';
require_once __DIR__ . '/services/FeedService.php';
require_once __DIR__ . '/services/FactionService.php';
require_once __DIR__ . '/services/LeaderboardService.php';

function getUnreadNotifCount(SQLite3 $db, int $uid): int {
    $stmt = $db->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :u AND is_read = 0');
    $stmt->bindValue(':u', $uid, SQLITE3_INTEGER);
    return (int)$stmt->execute()->fetchArray(SQLITE3_NUM)[0];
}

function getUnreadDmCount(SQLite3 $db, int $uid): int {
    $stmt = $db->prepare('SELECT COUNT(*) FROM messages WHERE receiver_id = :u AND is_read = 0');
    $stmt->bindValue(':u', $uid, SQLITE3_INTEGER);
    return (int)$stmt->execute()->fetchArray(SQLITE3_NUM)[0];
}

function sendNotification(SQLite3 $db, int $to_uid, int $from_uid, string $type, string $message, string $link = ''): void {
    if ($to_uid === $from_uid) return;
    $stmt = $db->prepare('INSERT INTO notifications (user_id, from_user_id, type, message, link) VALUES (:u,:f,:t,:m,:l)');
    $stmt->bindValue(':u', $to_uid, SQLITE3_INTEGER);
    $stmt->bindValue(':f', $from_uid, SQLITE3_INTEGER);
    $stmt->bindValue(':t', $type);
    $stmt->bindValue(':m', $message);
    $stmt->bindValue(':l', $link);
    $stmt->execute();
}

if (!function_exists('formatCompactCount')) {
    /**
     * Format counts with compact suffixes starting at 100k (100k, 100.1k, 1m, 1.1m, 1b).
     */
    function formatCompactCount(int $num): string {
        $sign = $num < 0 ? '-' : '';
        $n = abs($num);
        if ($n < 100000) {
            return $sign . (string)$n;
        }
        $tiers = [
            [1000000000, 100000000, 'b'],
            [1000000,    100000,    'm'],
            [100000,     100,       'k'],
        ];
        foreach ($tiers as [$threshold, $step, $suffix]) {
            if ($n >= $threshold) {
                $scaled = intdiv($n, $step);
                $whole = intdiv($scaled, 10);
                $dec = $scaled % 10;
                return $sign . $whole . ($dec > 0 ? '.' . $dec : '') . $suffix;
            }
        }
        return $sign . (string)$n;
    }
}

if (!function_exists('readJsonInput')) {
    function readJsonInput(): ?array {
        $raw = @file_get_contents('php://input');
        if (!is_string($raw) || trim($raw) === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }
}

function formatLocalTime(string $utcDateTime, string $format = 'H:i'): string {
    if ($utcDateTime === '') {
        return '';
    }
    $ts = strtotime($utcDateTime . ' UTC');
    if ($ts === false) {
        $ts = strtotime($utcDateTime);
    }
    if ($ts === false) {
        return '';
    }
    $dt = (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone(getEffectiveTimezone()));
    return $dt->format($format);
}

/**
 * Formats post/comment UTC timestamp like WhatsApp/Telegram:
 * - Same calendar year: "d M" (e.g. "14 Nov")
 * - Different calendar year: "d M Y" (e.g. "14 Nov 2026" when viewed in 2027)
 */
function formatSmartPostDate(string $utcDateTime, bool $includeTime = false, ?DateTimeImmutable $nowOverride = null): string {
    if ($utcDateTime === '') {
        return '';
    }
    $ts = strtotime($utcDateTime . ' UTC');
    if ($ts === false) {
        $ts = strtotime($utcDateTime);
    }
    if ($ts === false) {
        return '';
    }
    $tz = new DateTimeZone(getEffectiveTimezone());
    $dt = (new DateTimeImmutable('@' . $ts))->setTimezone($tz);
    $now = $nowOverride ? $nowOverride->setTimezone($tz) : new DateTimeImmutable('now', $tz);
    $dateStr = ($dt->format('Y') === $now->format('Y')) ? $dt->format('d M') : $dt->format('d M Y');
    return $includeTime ? ($dateStr . ', ' . $dt->format('H:i')) : $dateStr;
}
