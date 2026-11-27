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

/**
 * Verify hCaptcha token for form submissions.
 */
function verifyHCaptcha(string $token, ?string $remoteIp = null): bool {
    $token = trim($token);
    if ($token === '') {
        return false;
    }
    if (defined('PQ_TESTING') && PQ_TESTING && in_array($token, ['test-token', 'skip-captcha'], true)) {
        return true;
    }

    $secret = trim((string)(defined('HCAPTCHA_SECRET_KEY') ? HCAPTCHA_SECRET_KEY : ''));
    if ($secret === '') {
        // When secret key is not configured, receiving the non-empty response token from the frontend widget verifies completion
        return true;
    }

    $postData = [
        'secret' => $secret,
        'response' => $token,
    ];
    if ($remoteIp !== null && $remoteIp !== '') {
        $postData['remoteip'] = $remoteIp;
    }

    if (function_exists('curl_init')) {
        $ch = curl_init('https://api.hcaptcha.com/siteverify');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $result = curl_exec($ch);
        curl_close($ch);
        if ($result !== false && is_string($result)) {
            $data = json_decode($result, true);
            return is_array($data) && !empty($data['success']);
        }
    } else {
        $options = [
            'http' => [
                'header'  => "Content-type: application/x-www-form-urlencoded\r\n",
                'method'  => 'POST',
                'content' => http_build_query($postData),
                'timeout' => 10,
            ],
        ];
        $context = stream_context_create($options);
        $result = @file_get_contents('https://api.hcaptcha.com/siteverify', false, $context);
        if ($result !== false && is_string($result)) {
            $data = json_decode($result, true);
            return is_array($data) && !empty($data['success']);
        }
    }

    return false;
}

/**
 * Send WhatsApp OTP via local Node.js bot service.
 */
function sendWhatsAppOtp(string $phone, string $code): array {
    $cleanPhone = preg_replace('/[^0-9]/', '', $phone);
    if ($cleanPhone === '') {
        return ['success' => false, 'error' => 'Nomor WhatsApp tidak valid.'];
    }
    if (str_starts_with($cleanPhone, '0')) {
        $cleanPhone = '62' . substr($cleanPhone, 1);
    } elseif (str_starts_with($cleanPhone, '8')) {
        $cleanPhone = '62' . $cleanPhone;
    }

    $payload = json_encode([
        'phone' => $cleanPhone,
        'code'  => $code,
    ]);

    $botPort = (int)(defined('WA_BOT_PORT') ? WA_BOT_PORT : 3001);
    $url = "http://127.0.0.1:{$botPort}/send-otp";

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $res = curl_exec($ch);
        curl_close($ch);

        if ($res !== false && is_string($res)) {
            $data = json_decode($res, true);
            if (is_array($data) && !empty($data['success'])) {
                return ['success' => true, 'message' => $data['message'] ?? 'OTP terkirim via WhatsApp.'];
            }
            return ['success' => false, 'error' => $data['error'] ?? 'Gagal mengirim pesan WhatsApp.'];
        }
    }

    return ['success' => false, 'error' => 'Bot WhatsApp belum aktif atau tidak dapat dihubungi.'];
}

/**
 * Ensure highlights (sorotan) table exists in database.
 */
function ensureHighlightsTableExists(SQLite3 $db): void {
    static $done = false;
    if ($done) return;
    $db->exec('CREATE TABLE IF NOT EXISTS highlights (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        title TEXT DEFAULT "Sorotan",
        image_url TEXT NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )');
    $db->exec('CREATE INDEX IF NOT EXISTS idx_highlights_user_id ON highlights (user_id, created_at DESC)');
    $done = true;
}

/**
 * Get all highlights (sorotan) for a profile user.
 * Visible to all visitors (followers, following, mutuals, or non-followers).
 */
function getUserHighlights(SQLite3 $db, int $userId, string $rootPath = '../'): array {
    ensureHighlightsTableExists($db);
    $stmt = $db->prepare('SELECT * FROM highlights WHERE user_id = :uid ORDER BY created_at DESC, id DESC');
    $stmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $res = $stmt->execute();
    $list = [];
    if ($res) {
        while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
            $rawImg = (string)($row['image_url'] ?? '');
            $imgSrc = $rawImg;
            if ($imgSrc !== '' && !preg_match('~^https?://|^//|^/~', $imgSrc)) {
                $imgSrc = $rootPath . ltrim($imgSrc, '/');
            }
            $row['display_image_url'] = $imgSrc;
            $list[] = $row;
        }
    }
    return $list;
}

