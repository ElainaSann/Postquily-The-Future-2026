<?php
/**
 * UserTierService: Membership tiers, tier perks, role badges/icons,
 * client device/geo/locale helpers, trusted IP security, login completion,
 * and verification emails.
 */

function getUserMembershipTier(SQLite3 $db, int $userId): string {
    if ($userId <= 0) {
        return 'free';
    }
    $stmt = @$db->prepare('SELECT is_premium, role, membership_tier FROM users WHERE id = :id');
    if ($stmt === false) {
        $stmt = @$db->prepare('SELECT is_premium, role FROM users WHERE id = :id');
    }
    if ($stmt === false) {
        return 'free';
    }
    $stmt->bindValue(':id', $userId, SQLITE3_INTEGER);
    $exec = $stmt->execute();
    $result = $exec ? $exec->fetchArray(SQLITE3_ASSOC) : false;
    if (!$result) {
        return 'free';
    }
    $role = strtolower(trim((string)($result['role'] ?? '')));
    $tier = strtolower(trim((string)($result['membership_tier'] ?? '')));

    // Admin, Superadmin, Moderator, and Super share Super-tier capabilities
    if (in_array($role, ['admin', 'superadmin', 'moderator', 'super'], true) || $tier === 'super') {
        return 'super';
    }
    if ($role === 'medium' || $tier === 'medium') {
        return 'medium';
    }
    if ($role === 'basic' || $tier === 'basic' || (int)($result['is_premium'] ?? 0) === 1 || ($tier !== '' && $tier !== 'free')) {
        return 'basic';
    }
    return 'free';
}

function getUserTierPerks(SQLite3 $db, int $userId): array {
    $tier = getUserMembershipTier($db, $userId);
    $table = [
        'free' => [
            'tier' => 'free',
            'dm_webp_p' => 360,
            'public_chat_webp_p' => 360,
            'post_cooldown_ms' => 1000,
            'server_cooldown_sec' => 3.5,
            'sticker_monthly_limit' => 10,
            'allow_gif' => false,
            'allow_gif_post' => true,
            'allow_sticker_post' => true,
            'allow_gif_dm' => false,
            'allow_sticker_dm' => true,
            'allow_gif_public_chat' => false,
            'allow_sticker_public_chat' => true,
            'can_moderate' => false,
            'ad_free' => false,
            'maintenance_bypass' => false,
            'early_access' => false,
            'qle_extra_pct' => 0,
            'post_char_limit' => 500,
            'thread_max_parts' => 3,
            'edit_window_minutes' => 0,
            'draft_limit' => 0,
            'allow_schedule' => false,
            'pin_post_limit' => 1,
            'pin_style' => 'basic',
            'analytics_days' => 0,
            'allow_link_ctr' => false,
            'allow_banner' => true,
            'allow_banner_gif' => true,
            'allow_accent_color' => false,
            'allow_badge_toggle' => false,
            'allow_avatar_gif' => false,
            'allow_mood_pill' => false,
            'max_post_images' => 1,
            'poll_max_options' => 2,
            'poll_max_days' => 1,
            'bookmark_folder_limit' => 0,
            'mute_word_limit' => 5,
            'allow_dm_privacy' => false,
            'allow_hide_read_receipt' => false,
            'faction_create_limit' => 1,
            'faction_max_members' => 250,
            'faction_join_limit' => 3,
            'faction_officer_slots' => 3,
            'faction_pin_limit' => 2,
            'faction_custom_quests' => 2,
            'faction_branding' => 'basic',
            'faction_qle_win_bonus_pct' => 0,
            'faction_tag_style' => 'code',
            'faction_chat_webp_p' => 360,
            'faction_chat_allow_gif' => false,
            'faction_analytics_days' => 3,
            'faction_shoutout_weekly' => 0,
            'faction_trophy_slots' => 3,
            'faction_cosmetic_pack' => 'standard',
        ],
        'basic' => [
            'tier' => 'basic',
            'dm_webp_p' => 480,
            'public_chat_webp_p' => 360,
            'post_cooldown_ms' => 1000,
            'server_cooldown_sec' => 3.5,
            'sticker_monthly_limit' => 30,
            'allow_gif' => true,
            'allow_gif_post' => true,
            'allow_sticker_post' => true,
            'allow_gif_dm' => true,
            'allow_sticker_dm' => true,
            'allow_gif_public_chat' => false,
            'allow_sticker_public_chat' => true,
            'can_moderate' => false,
            'ad_free' => true,
            'maintenance_bypass' => false,
            'early_access' => false,
            'qle_extra_pct' => 10,
            'post_char_limit' => 1000,
            'thread_max_parts' => 6,
            'edit_window_minutes' => 10,
            'draft_limit' => 0,
            'allow_schedule' => false,
            'pin_post_limit' => 3,
            'pin_style' => 'basic',
            'analytics_days' => 1,
            'allow_link_ctr' => false,
            'allow_banner' => true,
            'allow_banner_gif' => true,
            'allow_accent_color' => true,
            'allow_badge_toggle' => false,
            'allow_avatar_gif' => false,
            'allow_mood_pill' => false,
            'max_post_images' => 2,
            'poll_max_options' => 4,
            'poll_max_days' => 3,
            'bookmark_folder_limit' => 2,
            'mute_word_limit' => 20,
            'allow_dm_privacy' => false,
            'allow_hide_read_receipt' => false,
            'faction_create_limit' => 3,
            'faction_max_members' => 1000,
            'faction_join_limit' => 5,
            'faction_officer_slots' => 10,
            'faction_pin_limit' => 5,
            'faction_custom_quests' => 5,
            'faction_branding' => 'custom_emblem',
            'faction_qle_win_bonus_pct' => 15,
            'faction_tag_style' => 'emblem',
            'faction_chat_webp_p' => 480,
            'faction_chat_allow_gif' => false,
            'faction_analytics_days' => 7,
            'faction_shoutout_weekly' => 1,
            'faction_trophy_slots' => 6,
            'faction_cosmetic_pack' => 'accent',
        ],
        'medium' => [
            'tier' => 'medium',
            'dm_webp_p' => 720,
            'public_chat_webp_p' => 480,
            'post_cooldown_ms' => 1000,
            'server_cooldown_sec' => 3.5,
            'sticker_monthly_limit' => 100,
            'allow_gif' => true,
            'allow_gif_post' => true,
            'allow_sticker_post' => true,
            'allow_gif_dm' => true,
            'allow_sticker_dm' => true,
            'allow_gif_public_chat' => true,
            'allow_sticker_public_chat' => true,
            'can_moderate' => false,
            'ad_free' => true,
            'maintenance_bypass' => false,
            'early_access' => true,
            'qle_extra_pct' => 45,
            'post_char_limit' => 2500,
            'thread_max_parts' => 12,
            'edit_window_minutes' => 1440,
            'draft_limit' => 5,
            'allow_schedule' => false,
            'pin_post_limit' => 5,
            'pin_style' => 'highlight',
            'analytics_days' => 7,
            'allow_link_ctr' => false,
            'allow_banner' => true,
            'allow_banner_gif' => true,
            'allow_accent_color' => true,
            'allow_badge_toggle' => true,
            'allow_avatar_gif' => false,
            'allow_mood_pill' => false,
            'max_post_images' => 4,
            'poll_max_options' => 6,
            'poll_max_days' => 7,
            'bookmark_folder_limit' => 5,
            'mute_word_limit' => 50,
            'allow_dm_privacy' => true,
            'allow_hide_read_receipt' => false,
            'faction_create_limit' => 5,
            'faction_max_members' => 10000,
            'faction_join_limit' => 10,
            'faction_officer_slots' => 25,
            'faction_pin_limit' => 10,
            'faction_custom_quests' => 10,
            'faction_branding' => 'banner',
            'faction_qle_win_bonus_pct' => 45,
            'faction_tag_style' => 'pill',
            'faction_chat_webp_p' => 480,
            'faction_chat_allow_gif' => true,
            'faction_analytics_days' => 14,
            'faction_shoutout_weekly' => 2,
            'faction_trophy_slots' => 12,
            'faction_cosmetic_pack' => 'stickers',
        ],
        'super' => [
            'tier' => 'super',
            'dm_webp_p' => 720,
            'public_chat_webp_p' => 720,
            'post_cooldown_ms' => 0,
            'server_cooldown_sec' => 2.5,
            'sticker_monthly_limit' => 300,
            'allow_gif' => true,
            'allow_gif_post' => true,
            'allow_sticker_post' => true,
            'allow_gif_dm' => true,
            'allow_sticker_dm' => true,
            'allow_gif_public_chat' => true,
            'allow_sticker_public_chat' => true,
            'can_moderate' => true,
            'ad_free' => true,
            'maintenance_bypass' => true,
            'early_access' => true,
            'qle_extra_pct' => 105,
            'post_char_limit' => 5000,
            'thread_max_parts' => 0,
            'edit_window_minutes' => -1,
            'draft_limit' => -1,
            'allow_schedule' => true,
            'pin_post_limit' => 10,
            'pin_style' => 'featured',
            'analytics_days' => 30,
            'allow_link_ctr' => true,
            'allow_banner' => true,
            'allow_banner_gif' => true,
            'allow_accent_color' => true,
            'allow_badge_toggle' => true,
            'allow_avatar_gif' => true,
            'allow_mood_pill' => true,
            'max_post_images' => 8,
            'poll_max_options' => 10,
            'poll_max_days' => 14,
            'bookmark_folder_limit' => -1,
            'mute_word_limit' => -1,
            'allow_dm_privacy' => true,
            'allow_hide_read_receipt' => true,
            'faction_create_limit' => 10,
            'faction_max_members' => 25000,
            'faction_join_limit' => 20,
            'faction_officer_slots' => 50,
            'faction_pin_limit' => 25,
            'faction_custom_quests' => 20,
            'faction_branding' => 'gif_banner',
            'faction_qle_win_bonus_pct' => 105,
            'faction_tag_style' => 'aura',
            'faction_chat_webp_p' => 720,
            'faction_chat_allow_gif' => true,
            'faction_analytics_days' => 30,
            'faction_shoutout_weekly' => 3,
            'faction_trophy_slots' => -1,
            'faction_cosmetic_pack' => 'champion',
        ],
    ];
    return $table[$tier] ?? $table['free'];
}

function isPremiumUser(SQLite3 $db, int $userId): bool {
    return getUserMembershipTier($db, $userId) !== 'free';
}

function getRoleIconType(string $role): string {
    if ($role === 'developer') return 'developer';
    if (in_array($role, ['admin', 'superadmin'], true)) return 'admin';
    if (in_array($role, ['moderator', 'super'], true)) return 'moderator';
    if ($role === 'medium') return 'medium';
    if ($role === 'basic') return 'basic';
    return '';
}

function getRoleBadgeSvg(string $type, int $size = 16): string {
    if ($type === 'developer') {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" aria-hidden="true">'
            . '<path d="M12 2l2.2 1.9 2.9-.3 1.1 2.7 2.6 1.3-.3 2.9 1.9 2.2-1.9 2.2.3 2.9-2.6 1.3-1.1 2.7-2.9-.3L12 22l-2.2-1.9-2.9.3-1.1-2.7-2.6-1.3.3-2.9L1.6 12l1.9-2.2-.3-2.9 2.6-1.3 1.1-2.7 2.9.3L12 2z" fill="#16a34a"/>'
            . '<path d="M8.5 9.5L6 12l2.5 2.5M15.5 9.5L18 12l-2.5 2.5M13 8.5l-2 7" fill="none" stroke="#ffffff" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"/>'
            . '</svg>';
    }
    if ($type === 'admin') {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" aria-hidden="true">'
            . '<path d="M12 2l2.2 1.9 2.9-.3 1.1 2.7 2.6 1.3-.3 2.9 1.9 2.2-1.9 2.2.3 2.9-2.6 1.3-1.1 2.7-2.9-.3L12 22l-2.2-1.9-2.9.3-1.1-2.7-2.6-1.3.3-2.9L1.6 12l1.9-2.2-.3-2.9 2.6-1.3 1.1-2.7 2.9.3L12 2z" fill="#7c3aed"/>'
            . '<path d="M8.6 12.2l2.3 2.3 4.8-5" fill="none" stroke="#ffffff" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"/>'
            . '</svg>';
    }
    if ($type === 'moderator') {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" aria-hidden="true">'
            . '<path d="M12 2l2.2 1.9 2.9-.3 1.1 2.7 2.6 1.3-.3 2.9 1.9 2.2-1.9 2.2.3 2.9-2.6 1.3-1.1 2.7-2.9-.3L12 22l-2.2-1.9-2.9.3-1.1-2.7-2.6-1.3.3-2.9L1.6 12l1.9-2.2-.3-2.9 2.6-1.3 1.1-2.7 2.9.3L12 2z" fill="#eab308"/>'
            . '<path d="M8.6 12.2l2.3 2.3 4.8-5" fill="none" stroke="#ffffff" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"/>'
            . '</svg>';
    }
    if ($type === 'medium') {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 16 16" aria-hidden="true">'
            . '<path d="M3.1.7a.5.5 0 0 1 .4-.2h9a.5.5 0 0 1 .4.2l2.976 3.974c.149.185.156.45.01.644L8.4 15.3a.5.5 0 0 1-.8 0L.1 5.3a.5.5 0 0 1 0-.6l3-4zm11.386 3.785-1.806-2.41-.776 2.413 2.582-.003zm-3.633.004.961-2.989H4.186l.963 2.995zM5.47 5.495 8 13.366l2.532-7.876-5.062.005zm-1.371-.999-.78-2.422-1.818 2.425zM1.499 5.5l5.113 6.817-2.192-6.82zm7.889 6.817 5.123-6.83-2.928.002L8.388 12.317z" fill="#0d6efd"/>'
            . '</svg>';
    }
    if ($type === 'basic') {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" aria-hidden="true">'
            . '<path d="M12 2.4l2.9 5.9 6.5.9-4.7 4.6 1.1 6.5L12 17.2l-5.8 3.1 1.1-6.5L2.6 9.2l6.5-.9L12 2.4z" fill="#0d6efd"/>'
            . '</svg>';
    }
    if ($type === 'prototype') {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" aria-hidden="true">'
            . '<path d="M12 2l8.5 4.9v10.2L12 22l-8.5-4.9V6.9L12 2z" fill="#2563eb"/>'
            . '<path d="M9.6 9.2L6.8 12l2.8 2.8M14.4 9.2L17.2 12l-2.8 2.8M12.9 8.4l-1.8 7.2" fill="none" stroke="#ffffff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>'
            . '</svg>';
    }
    return '';
}

function getRoleBadgeSvgDataUri(string $type = 'admin'): string {
    $svg = getRoleBadgeSvg($type, 80);
    return $svg ? ('data:image/svg+xml;utf8,' . rawurlencode($svg)) : '';
}

function getAdminCheckmarkSvg(int $size = 16): string {
    return getRoleBadgeSvg('admin', $size);
}

function getAdminBadgeSvgDataUri(): string {
    return getRoleBadgeSvgDataUri('admin');
}

function getUserRoleIconHtml(string $role, int $size = 16, ?int $qlLevel = null): string {
    $type = getRoleIconType($role);
    $badgeHtml = '';
    if ($type !== '') {
        $titles = [
            'developer' => 'Developer Postquily',
            'admin' => 'Admin Postquily',
            'moderator' => 'Moderator Postquily',
            'medium' => 'Member Medium',
            'basic' => 'Member Basic',
        ];
        $title = $titles[$type] ?? 'Member';
        $badgeHtml = '<span class="role-inline-badge role-inline-' . $type . '" title="' . $title . '" aria-label="' . $title . '" style="display:inline-flex;align-items:center;vertical-align:middle;line-height:1;flex-shrink:0;">'
            . getRoleBadgeSvg($type, $size)
            . '</span>';
    }
    if ($qlLevel !== null && $qlLevel >= 1 && function_exists('getQlBadgeHtml')) {
        $badgeHtml .= getQlBadgeHtml($qlLevel);
    }
    return $badgeHtml;
}

function getAdminCheckmarkHtml(string $role, int $size = 16, ?int $qlLevel = null): string {
    return getUserRoleIconHtml($role, $size, $qlLevel);
}

function getRoleBadgeHtml(string $role, bool $isPremium = false): string {
    $badges = '';
    if ($role === 'superadmin') {
        $badges .= '<span class="role-badge superadmin" title="Super Administrator"><i class="bi bi-star-fill"></i><span>Verified</span></span>';
    } elseif ($role === 'admin') {
        $badges .= '<span class="role-badge admin" title="Administrator"><i class="bi bi-shield-check-fill"></i><span>Admin</span></span>';
    }
    if ($isPremium) {
        $badges .= '<span class="role-badge premium" title="Premium User"><i class="bi bi-gem"></i><span>Premium</span></span>';
    }
    return $badges;
}

function getPremiumBadgeHtml(): string {
    return '<span class="role-badge premium" title="Premium User"><i class="bi bi-gem"></i><span>Premium</span></span>';
}

function detectBrowser($userAgent = null) {
    $ua = $userAgent ?: ($_SERVER['HTTP_USER_AGENT'] ?? '');
    if (stripos($ua, 'Edg') !== false) return 'Edge';
    if (stripos($ua, 'Chrome') !== false) return 'Chrome';
    if (stripos($ua, 'Firefox') !== false) return 'Firefox';
    if (stripos($ua, 'Safari') !== false) return 'Safari';
    if (stripos($ua, 'Opera') !== false || stripos($ua, 'OPR') !== false) return 'Opera';
    return 'Unknown';
}

function getDeviceName($userAgent = null) {
    $ua = $userAgent ?: ($_SERVER['HTTP_USER_AGENT'] ?? '');
    if (stripos($ua, 'Windows') !== false) return 'Windows';
    if (stripos($ua, 'Mac') !== false) return 'macOS';
    if (stripos($ua, 'Linux') !== false && stripos($ua, 'Android') === false) return 'Linux';
    if (stripos($ua, 'Android') !== false) return 'Android';
    if (stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false) return 'iOS';
    return 'Unknown Device';
}

function getClientIp(): string {
    $headers = ['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'];
    foreach ($headers as $key) {
        if (empty($_SERVER[$key])) continue;
        $parts = explode(',', (string)$_SERVER[$key]);
        $ip = trim($parts[0]);
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
    }
    return '';
}

function getClientCountryCode(): string {
    foreach (['HTTP_CF_IPCOUNTRY', 'HTTP_X_VERCEL_IP_COUNTRY', 'HTTP_GEOIP_COUNTRY_CODE', 'GEOIP_COUNTRY_CODE'] as $hdr) {
        if (!empty($_SERVER[$hdr])) {
            $cc = strtoupper(trim((string)$_SERVER[$hdr]));
            if (preg_match('/^[A-Z]{2}$/', $cc) && $cc !== 'XX' && $cc !== 'T1') {
                return $cc;
            }
        }
    }

    $ip = getClientIp();
    if ($ip === '') {
        return 'ID';
    }

    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return 'ID';
    }

    if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['pq_geo_ip'][$ip])) {
        $cached = $_SESSION['pq_geo_ip'][$ip];
        if (is_array($cached) && !empty($cached['cc']) && (time() - (int)($cached['ts'] ?? 0)) < 300) {
            return (string)$cached['cc'];
        }
    }

    $detected = '';
    $urls = [
        'http://ip-api.com/json/' . rawurlencode($ip) . '?fields=status,countryCode',
        'https://ipwho.is/' . rawurlencode($ip)
    ];
    foreach ($urls as $url) {
        $raw = false;
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 1,
                CURLOPT_TIMEOUT => 2,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_USERAGENT => 'PostquilyGeo/1.0'
            ]);
            $raw = curl_exec($ch);
            curl_close($ch);
        }
        if ($raw === false) {
            $ctx = stream_context_create(['http' => ['timeout' => 1.5, 'ignore_errors' => true]]);
            $raw = @file_get_contents($url, false, $ctx);
        }
        if (is_string($raw) && $raw !== '') {
            $data = json_decode($raw, true);
            $cc = strtoupper(trim((string)($data['countryCode'] ?? $data['country_code'] ?? '')));
            if (preg_match('/^[A-Z]{2}$/', $cc)) {
                $detected = $cc;
                break;
            }
        }
    }

    if ($detected !== '' && session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['pq_geo_ip'] = [$ip => ['cc' => $detected, 'ts' => time()]];
    }

    return $detected;
}

function getEffectiveLanguage(?SQLite3 $db = null): string {
    $cc = getClientCountryCode();
    if ($cc === 'ID') {
        return 'id';
    }
    if ($cc !== '') {
        return 'en';
    }
    if ($db instanceof SQLite3 && isset($_SESSION['user_id'])) {
        $uLang = $db->querySingle('SELECT language FROM users WHERE id=' . (int)$_SESSION['user_id']);
        if ($uLang === 'en') return 'en';
    }
    return 'id';
}

function getEffectiveTimezone(): string {
    return (getClientCountryCode() === 'ID') ? 'Asia/Jakarta' : 'UTC';
}

function isIpTrusted(SQLite3 $db, int $userId, string $ip): bool {
    if ($ip === '') return false;
    $stmt = $db->prepare("SELECT id FROM user_trusted_ips WHERE user_id = :uid AND ip_address = :ip");
    $stmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $stmt->bindValue(':ip', $ip);
    return (bool)$stmt->execute()->fetchArray(SQLITE3_ASSOC);
}

function trustIp(SQLite3 $db, int $userId, string $ip): void {
    if ($ip === '') return;
    $stmt = $db->prepare("SELECT id FROM user_trusted_ips WHERE user_id = :uid AND ip_address = :ip");
    $stmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $stmt->bindValue(':ip', $ip);
    if (!$stmt->execute()->fetchArray(SQLITE3_ASSOC)) {
        $ins = $db->prepare("INSERT INTO user_trusted_ips (user_id, ip_address, last_login) VALUES (:uid, :ip, datetime('now'))");
        $ins->bindValue(':uid', $userId, SQLITE3_INTEGER);
        $ins->bindValue(':ip', $ip);
        $ins->execute();
    } else {
        $upd = $db->prepare("UPDATE user_trusted_ips SET last_login = datetime('now') WHERE user_id = :uid AND ip_address = :ip");
        $upd->bindValue(':uid', $userId, SQLITE3_INTEGER);
        $upd->bindValue(':ip', $ip);
        $upd->execute();
    }
}

function completeLogin(SQLite3 $db, SQLite3 $analyticsDb, array $userData): void {
    require_once __DIR__ . '/../superadmin_gate.php';
    if (isSuperAdminRole($userData)) {
        $gatePassed = !empty($_SESSION['_superadmin_gate_passed'])
            && (int)($_SESSION['_superadmin_gate_user_id'] ?? 0) === (int)($userData['id'] ?? 0)
            && hasSuperAdminGateConfigured((string)($userData['username'] ?? ''));
        if (!$gatePassed) {
            throw new RuntimeException('SuperAdmin gate verification required before completeLogin().');
        }
    }

    session_regenerate_id(true);

    $_SESSION['user_id']      = $userData['id'];
    $_SESSION['username']     = $userData['username'];
    $_SESSION['role']         = $userData['role'];
    $_SESSION['avatar_url']   = $userData['avatar_url'] ?? '';
    $_SESSION['login_time']   = time();
    $_SESSION['mls_enabled']  = (int)($userData['multi_layer_security'] ?? 0);

    if (($userData['onboarded'] ?? 0) === 0) {
        $_SESSION['show_onboarding'] = true;
    }

    if (empty($userData['date_of_birth'])) {
        $_SESSION['needs_dob'] = true;
    } elseif ((int)$userData['date_of_birth'] > 2010 && !($userData['is_kids_restricted'] ?? 0)) {
        $_SESSION['kids_pending'] = true;
    }

    // Record device
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $browser = detectBrowser($ua);
    $deviceName = getDeviceName($ua);
    $ip = getClientIp();

    $stmtDev = $db->prepare("SELECT id FROM user_devices WHERE user_id = :uid AND browser = :browser AND device_name = :dname");
    $stmtDev->bindValue(':uid', $userData['id'], SQLITE3_INTEGER);
    $stmtDev->bindValue(':browser', $browser);
    $stmtDev->bindValue(':dname', $deviceName);
    $existingDevice = $stmtDev->execute()->fetchArray(SQLITE3_ASSOC);
    if ($existingDevice) {
        $stmtUpd = $db->prepare("UPDATE user_devices SET last_login = datetime('now'), ip_address = :ip WHERE id = :id");
        $stmtUpd->bindValue(':ip', $ip);
        $stmtUpd->bindValue(':id', $existingDevice['id'], SQLITE3_INTEGER);
        $stmtUpd->execute();
    } else {
        $stmtIns = $db->prepare("INSERT INTO user_devices (user_id, device_name, browser, ip_address, last_login) VALUES (:uid, :dname, :browser, :ip, datetime('now'))");
        $stmtIns->bindValue(':uid', $userData['id'], SQLITE3_INTEGER);
        $stmtIns->bindValue(':dname', $deviceName);
        $stmtIns->bindValue(':browser', $browser);
        $stmtIns->bindValue(':ip', $ip);
        $stmtIns->execute();
    }

    // Analytics
    $stmtAna = $analyticsDb->prepare("INSERT INTO analytics_sessions (user_id, browser, device, os, ip_address) VALUES (:uid, :browser, :device, :os, :ip)");
    $stmtAna->bindValue(':uid', $userData['id'], SQLITE3_INTEGER);
    $stmtAna->bindValue(':browser', $browser);
    $stmtAna->bindValue(':device', $deviceName);
    $stmtAna->bindValue(':os', $deviceName);
    $stmtAna->bindValue(':ip', $ip);
    $stmtAna->execute();
}

function sendVerificationEmail(string $email, string $username, string $token): bool {
    require_once __DIR__ . '/../smtp_mailer.php';
    $verifyLink = SITE_URL . '/api/verify_email.php?token=' . urlencode($token);

    $html = emailLayout('Verifikasi Email', $username, '
        <div style="text-align:center;margin-bottom:24px;">
            <div style="display:inline-block;background:linear-gradient(135deg,#0d6efd,#0056b3);width:72px;height:72px;border-radius:50%;line-height:72px;margin-bottom:16px;">
                <span style="font-size:32px;">&#x2709;</span>
            </div>
        </div>
        <h1 style="font-size:24px;font-weight:800;margin:0 0 8px;color:#000;">Verifikasi Email Kamu</h1>
        <p style="color:#666;font-size:15px;line-height:1.6;margin:0 0 24px;">
            Hi <strong style="color:#000;">' . htmlspecialchars($username) . '</strong>,<br>
            selamat datang di Postquily! Klik tombol di bawah untuk memverifikasi alamat email kamu.
        </p>
        <a href="' . $verifyLink . '" style="display:inline-block;background:linear-gradient(135deg,#000,#222);color:#ffffff;text-decoration:none;padding:14px 40px;border-radius:99px;font-weight:700;font-size:15px;letter-spacing:0.3px;">Verifikasi Email</a>
        <p style="margin-top:20px;font-size:13px;color:#999;line-height:1.6;">
            Atau paste link ini di browser kamu:<br>
            <a href="' . $verifyLink . '" style="color:#0d6efd;text-decoration:none;word-break:break-all;">' . $verifyLink . '</a>
        </p>
        <p style="font-size:12px;color:#bbb;margin-top:16px;">Link ini akan expired dalam 24 jam.</p>
    ');

    return smtpSendMail($email, 'Verifikasi email kamu - Postquily', $html);
}
