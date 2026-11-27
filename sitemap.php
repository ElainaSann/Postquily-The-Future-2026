<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';

header('Content-Type: application/xml; charset=utf-8');
header('X-Robots-Tag: noindex, follow');

$siteUrl = rtrim(function_exists('getSiteUrl') ? getSiteUrl() : 'https://postquily.com', '/');

/**
 * Convert SQLite date string to ISO 8601 XML format.
 */
function sitemapIsoDate(string $rawDate): string {
    $rawDate = trim($rawDate);
    if ($rawDate === '') {
        return gmdate('Y-m-d\TH:i:s+00:00');
    }
    try {
        $dt = new DateTimeImmutable($rawDate, new DateTimeZone('UTC'));
        return $dt->format('Y-m-d\TH:i:s+00:00');
    } catch (Throwable) {
        return gmdate('Y-m-d\TH:i:s+00:00');
    }
}

/**
 * Helper to emit a single <url> entry.
 */
function emitSitemapUrl(string $loc, string $lastmod, string $changefreq, string $priority): void {
    echo "  <url>\n";
    echo '    <loc>' . htmlspecialchars($loc, ENT_XML1, 'UTF-8') . "</loc>\n";
    echo '    <lastmod>' . htmlspecialchars($lastmod, ENT_XML1, 'UTF-8') . "</lastmod>\n";
    echo '    <changefreq>' . htmlspecialchars($changefreq, ENT_XML1, 'UTF-8') . "</changefreq>\n";
    echo '    <priority>' . htmlspecialchars($priority, ENT_XML1, 'UTF-8') . "</priority>\n";
    echo "  </url>\n";
}

echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
echo "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";

$nowIso = gmdate('Y-m-d\TH:i:s+00:00');

// 1. Core static pages
$corePages = [
    ['loc' => $siteUrl . '/',           'changefreq' => 'daily',   'priority' => '1.0'],
    ['loc' => $siteUrl . '/explore/',   'changefreq' => 'hourly',  'priority' => '0.9'],
    ['loc' => $siteUrl . '/leaderboard/', 'changefreq' => 'daily', 'priority' => '0.8'],
    ['loc' => $siteUrl . '/factions/',  'changefreq' => 'daily',   'priority' => '0.8'],
    ['loc' => $siteUrl . '/member/',    'changefreq' => 'weekly',  'priority' => '0.7'],
    ['loc' => $siteUrl . '/support/',   'changefreq' => 'monthly', 'priority' => '0.5'],
];
foreach ($corePages as $cp) {
    emitSitemapUrl($cp['loc'], $nowIso, $cp['changefreq'], $cp['priority']);
}

// 2. Published User Posts
if (isset($db) && $db instanceof SQLite3) {
    $postsStmt = @$db->prepare("
        SELECT posts.id, posts.public_code, posts.created_at, posts.edited_at, users.username
        FROM posts
        JOIN users ON posts.user_id = users.id
        WHERE COALESCE(posts.status, 'published') = 'published'
          AND users.is_active = 1
          AND COALESCE(users.is_permanent_ban, 0) = 0
        ORDER BY posts.id DESC
        LIMIT 25000
    ");

    if ($postsStmt) {
        $pRes = $postsStmt->execute();
        while ($pRes && ($post = $pRes->fetchArray(SQLITE3_ASSOC))) {
            $code = trim((string)($post['public_code'] ?? ''));
            if ($code === '' && function_exists('ensurePostPublicCode')) {
                $code = ensurePostPublicCode($db, (int)$post['id']);
            }
            $username = trim((string)($post['username'] ?? ''));
            if ($code !== '' && $username !== '') {
                $postUrl = $siteUrl . '/' . rawurlencode($username) . '/status/' . rawurlencode($code);
            } elseif ($code !== '') {
                $postUrl = $siteUrl . '/post/' . rawurlencode($code);
            } else {
                $postUrl = $siteUrl . '/post/?id=' . (int)$post['id'];
            }
            $postLastmod = sitemapIsoDate((string)(!empty($post['edited_at']) ? $post['edited_at'] : $post['created_at']));
            emitSitemapUrl($postUrl, $postLastmod, 'weekly', '0.8');
        }
    }

    // 3. User Profiles
    $usersStmt = @$db->prepare("
        SELECT username, created_at
        FROM users
        WHERE is_active = 1
          AND COALESCE(is_permanent_ban, 0) = 0
        ORDER BY id DESC
        LIMIT 10000
    ");

    if ($usersStmt) {
        $uRes = $usersStmt->execute();
        while ($uRes && ($usr = $uRes->fetchArray(SQLITE3_ASSOC))) {
            $uName = trim((string)($usr['username'] ?? ''));
            if ($uName === '') {
                continue;
            }
            $profileUrl = $siteUrl . '/profile/' . rawurlencode($uName);
            $profileLastmod = sitemapIsoDate((string)($usr['created_at'] ?? ''));
            emitSitemapUrl($profileUrl, $profileLastmod, 'daily', '0.7');
        }
    }

    // 4. Public Factions
    $factionsStmt = @$db->prepare("
        SELECT slug, created_at
        FROM factions
        WHERE is_active = 1
        ORDER BY id DESC
        LIMIT 2000
    ");

    if ($factionsStmt) {
        $fRes = $factionsStmt->execute();
        while ($fRes && ($fac = $fRes->fetchArray(SQLITE3_ASSOC))) {
            $slug = trim((string)($fac['slug'] ?? ''));
            if ($slug === '') {
                continue;
            }
            $facUrl = $siteUrl . '/factions/' . rawurlencode($slug);
            $facLastmod = sitemapIsoDate((string)($fac['created_at'] ?? ''));
            emitSitemapUrl($facUrl, $facLastmod, 'weekly', '0.6');
        }
    }
}

echo "</urlset>\n";
