<?php

declare(strict_types=1);

function lamanSanitizeHttpUrl(string $raw): string
{
    $clean = trim(str_replace(["\r", "\n", "\0"], '', $raw));
    if ($clean === '') {
        return '';
    }
    $parts = parse_url($clean);
    if (!is_array($parts)) {
        return '';
    }
    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    $host = strtolower((string) ($parts['host'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
        return '';
    }
    $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
    $path = isset($parts['path']) ? rtrim((string) $parts['path'], '/') : '';
    return $scheme . '://' . $host . $port . $path;
}

function isBridgeSqliteCandidate(string $filePath): bool
{
    if (!is_file($filePath) || !is_readable($filePath) || filesize($filePath) === 0) {
        return false;
    }
    try {
        $probe = new SQLite3($filePath, SQLITE3_OPEN_READONLY);
        $probe->busyTimeout(1500);
        $cnt = (int) $probe->querySingle(
            "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name IN ('dining_places', 'place_shares')"
        );
        $probe->close();
        return $cnt === 2;
    } catch (Throwable) {
        return false;
    }
}

function discoverLamanBridgeDbPath(?SQLite3 $postquilyDb = null): ?string
{
    static $cached = false;
    if ($cached !== false) {
        return $cached;
    }

    $envPath = trim((string) (getenv('LAMANKITA_BRIDGE_DB') ?: ''));
    if ($envPath !== '' && isBridgeSqliteCandidate($envPath)) {
        return $cached = $envPath;
    }

    if ($postquilyDb instanceof SQLite3) {
        try {
            $cfgPath = trim((string) $postquilyDb->querySingle("SELECT value FROM settings WHERE key = 'lamankita_bridge_db'"));
            if ($cfgPath !== '' && isBridgeSqliteCandidate($cfgPath)) {
                return $cached = $cfgPath;
            }
        } catch (Throwable) {
        }
    }

    // Heuristic discovery relative to app directory without hardcoding system root/user paths.
    $appRoot = defined('ROOT') ? ROOT : dirname(__DIR__);
    $siblingParent = dirname($appRoot);
    $patterns = [
        $siblingParent . '/*/database/*.sqlite',
        $siblingParent . '/*/database/*.db',
        $siblingParent . '/*/*.sqlite',
        $siblingParent . '/*/*/database/*.sqlite',
        $appRoot . '/database/*.sqlite',
    ];

    $candidates = [];
    foreach ($patterns as $pattern) {
        $matches = glob($pattern);
        if (is_array($matches)) {
            foreach ($matches as $m) {
                $candidates[$m] = true;
            }
        }
    }

    // Prefer dedicated bridge db filenames first before probing other sqlite files.
    $paths = array_keys($candidates);
    usort($paths, static function (string $a, string $b): int {
        $aScore = (stripos(basename($a), 'bridge') !== false ? 0 : 1);
        $bScore = (stripos(basename($b), 'bridge') !== false ? 0 : 1);
        return $aScore <=> $bScore ?: strcmp($a, $b);
    });

    foreach ($paths as $candidatePath) {
        if (isBridgeSqliteCandidate($candidatePath)) {
            return $cached = $candidatePath;
        }
    }

    return $cached = null;
}

function openLamanBridgeDb(bool $writable = false, ?SQLite3 $postquilyDb = null): ?SQLite3
{
    $path = discoverLamanBridgeDbPath($postquilyDb);
    if ($path === null) {
        return null;
    }
    try {
        $flags = ($writable && is_writable($path)) ? SQLITE3_OPEN_READWRITE : SQLITE3_OPEN_READONLY;
        $bridge = new SQLite3($path, $flags);
        $bridge->busyTimeout(3000);
        return $bridge;
    } catch (Throwable) {
        return null;
    }
}

function resolveLamanOrderBaseUrl(?SQLite3 $bridgeDb = null, ?SQLite3 $postquilyDb = null): string
{
    $envUrl = lamanSanitizeHttpUrl((string) (getenv('LAMANKITA_ORDER_URL') ?: ''));
    if ($envUrl !== '') {
        return $envUrl;
    }

    if ($postquilyDb instanceof SQLite3) {
        try {
            $cfgUrl = lamanSanitizeHttpUrl((string) $postquilyDb->querySingle("SELECT value FROM settings WHERE key = 'lamankita_order_url'"));
            if ($cfgUrl !== '') {
                return $cfgUrl;
            }
        } catch (Throwable) {
        }
    }

    $localBridge = $bridgeDb ?? openLamanBridgeDb(false, $postquilyDb);
    if ($localBridge instanceof SQLite3) {
        try {
            $row = $localBridge->querySingle("SELECT base_url, is_domain_locked FROM partner_apps WHERE app_key = 'lamankita-order' LIMIT 1", true);
            if (is_array($row)) {
                $bridgeUrl = lamanSanitizeHttpUrl((string) ($row['base_url'] ?? ''));
                if ($bridgeUrl !== '') {
                    return $bridgeUrl;
                }
            }
        } catch (Throwable) {
        } finally {
            if ($bridgeDb === null) {
                $localBridge->close();
            }
        }
    }

    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $scheme = $isHttps ? 'https' : 'http';
    $rawHost = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '127.0.0.1')));
    $host = explode(':', $rawHost)[0];
    if ($host === '' || preg_match('/^[a-z0-9.-]+$/', $host) !== 1) {
        $host = '127.0.0.1';
    }
    return $scheme . '://' . $host . ':8000';
}

function formatBridgePlaceRow(array $row, string $baseUrl): array
{
    $slug = (string) ($row['slug'] ?? '');
    $coverPath = trim((string) ($row['cover_image_path'] ?? ''));
    $logoPath = trim((string) ($row['logo_path'] ?? ''));

    $coverUrl = (string) ($row['cover_image_url'] ?? '');
    if ($coverUrl === '' && $coverPath !== '') {
        $coverUrl = $baseUrl . '/uploads/' . ltrim($coverPath, '/');
    }
    $logoUrl = (string) ($row['logo_url'] ?? '');
    if ($logoUrl === '' && $logoPath !== '') {
        $logoUrl = $baseUrl . '/uploads/' . ltrim($logoPath, '/');
    }

    return [
        'restaurant_id' => (int) ($row['restaurant_id'] ?? 0),
        'slug' => $slug,
        'name' => (string) ($row['name'] ?? ''),
        'tagline' => (string) ($row['tagline'] ?? ''),
        'address' => (string) ($row['address'] ?? ''),
        'phone' => (string) ($row['phone'] ?? ''),
        'maps_url' => lamanSanitizeHttpUrl((string) ($row['maps_url'] ?? '')),
        'price_range' => (string) ($row['price_range'] ?? ''),
        'menu_count' => (int) ($row['menu_count'] ?? 0),
        'cover_image_url' => lamanSanitizeHttpUrl($coverUrl),
        'logo_url' => lamanSanitizeHttpUrl($logoUrl),
        'go_url' => $baseUrl . '/go/place/' . rawurlencode($slug),
        'order_url' => $baseUrl . '/order/' . rawurlencode($slug),
    ];
}

function searchLamanPlaces(string $query = '', int $limit = 20, ?SQLite3 $postquilyDb = null): array
{
    $lim = max(1, min(40, $limit));
    $q = trim($query);
    $bridge = openLamanBridgeDb(false, $postquilyDb);
    $baseUrl = resolveLamanOrderBaseUrl($bridge, $postquilyDb);

    if ($bridge instanceof SQLite3) {
        try {
            if ($q !== '') {
                $stmt = $bridge->prepare('SELECT * FROM dining_places WHERE is_active = 1 AND (name LIKE :q OR address LIKE :q OR tagline LIKE :q OR slug LIKE :q) ORDER BY menu_count DESC, id ASC LIMIT :lim');
                $stmt->bindValue(':q', '%' . $q . '%', SQLITE3_TEXT);
            } else {
                $stmt = $bridge->prepare('SELECT * FROM dining_places WHERE is_active = 1 ORDER BY menu_count DESC, id ASC LIMIT :lim');
            }
            $stmt->bindValue(':lim', $lim, SQLITE3_INTEGER);
            $res = $stmt->execute();
            $places = [];
            while ($res && ($row = $res->fetchArray(SQLITE3_ASSOC))) {
                $places[] = formatBridgePlaceRow($row, $baseUrl);
            }
            return ['mode' => 'local_bridge_db', 'base_url' => $baseUrl, 'places' => $places];
        } finally {
            $bridge->close();
        }
    }

    // Remote HTTP API fallback for per-domain deployment
    if (function_exists('curl_init')) {
        $endpoint = $baseUrl . '/api/bridge/places?q=' . urlencode($q) . '&limit=' . $lim;
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 4,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $raw = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code === 200 && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && !empty($decoded['success']) && is_array($decoded['places'] ?? null)) {
                $remoteBase = lamanSanitizeHttpUrl((string) ($decoded['base_url'] ?? $baseUrl)) ?: $baseUrl;
                $places = array_map(static fn (array $r): array => formatBridgePlaceRow($r, $remoteBase), $decoded['places']);
                return ['mode' => 'remote_http_api', 'base_url' => $remoteBase, 'places' => $places];
            }
        }
    }

    return ['mode' => 'unavailable', 'base_url' => $baseUrl, 'places' => []];
}

function findLamanPlaceBySlug(string $slug, ?SQLite3 $postquilyDb = null): ?array
{
    $cleanSlug = strtolower(trim($slug));
    if ($cleanSlug === '' || preg_match('/^[a-z0-9-]+$/', $cleanSlug) !== 1) {
        return null;
    }

    $bridge = openLamanBridgeDb(false, $postquilyDb);
    $baseUrl = resolveLamanOrderBaseUrl($bridge, $postquilyDb);
    if ($bridge instanceof SQLite3) {
        try {
            $stmt = $bridge->prepare('SELECT * FROM dining_places WHERE LOWER(slug) = :s AND is_active = 1 LIMIT 1');
            $stmt->bindValue(':s', $cleanSlug, SQLITE3_TEXT);
            $res = $stmt->execute();
            $row = $res ? $res->fetchArray(SQLITE3_ASSOC) : false;
            return is_array($row) ? formatBridgePlaceRow($row, $baseUrl) : null;
        } finally {
            $bridge->close();
        }
    }

    $search = searchLamanPlaces($cleanSlug, 10, $postquilyDb);
    foreach ($search['places'] as $p) {
        if (strtolower((string) ($p['slug'] ?? '')) === $cleanSlug) {
            return $p;
        }
    }
    return null;
}

function registerPostquilyPlaceShare(array $place, int $postId, string $username, string $caption, ?SQLite3 $postquilyDb = null): void
{
    $bridge = openLamanBridgeDb(true, $postquilyDb);
    $now = date('Y-m-d H:i:s');
    $snippet = function_exists('mb_substr') ? mb_substr(trim($caption), 0, 180) : substr(trim($caption), 0, 180);

    if ($bridge instanceof SQLite3) {
        try {
            $stmt = $bridge->prepare(
                'INSERT INTO place_shares (app_source, external_post_id, restaurant_id, place_slug, shared_by_handle, caption_snippet, clicks_count, orders_count, revenue_total, created_at, updated_at)
                 VALUES ("postquily", :pid, :rid, :slug, :user, :cap, 0, 0, 0, :now, :now)'
            );
            $stmt->bindValue(':pid', (string) $postId, SQLITE3_TEXT);
            $stmt->bindValue(':rid', (int) ($place['restaurant_id'] ?? 0), SQLITE3_INTEGER);
            $stmt->bindValue(':slug', (string) ($place['slug'] ?? ''), SQLITE3_TEXT);
            $stmt->bindValue(':user', substr(trim($username), 0, 64), SQLITE3_TEXT);
            $stmt->bindValue(':cap', $snippet, SQLITE3_TEXT);
            $stmt->bindValue(':now', $now, SQLITE3_TEXT);
            $stmt->execute();
            return;
        } catch (Throwable) {
        } finally {
            $bridge->close();
        }
    }

    // Remote HTTP sync when scaled to separate domain
    if (function_exists('curl_init')) {
        $baseUrl = resolveLamanOrderBaseUrl(null, $postquilyDb);
        $body = json_encode([
            'app_source' => 'postquily',
            'external_post_id' => (string) $postId,
            'place_slug' => (string) ($place['slug'] ?? ''),
            'shared_by_handle' => $username,
            'caption_snippet' => $snippet,
        ]);
        if (!is_string($body)) {
            return;
        }
        $headers = ['Content-Type: application/json'];
        $secret = function_exists('getBridgeSharedSecret')
            ? getBridgeSharedSecret()
            : trim((string) (getenv('BRIDGE_SHARED_SECRET') ?: ''));
        if ($secret !== '') {
            $ts = (string) time();
            $nonce = bin2hex(random_bytes(16));
            $sig = hash_hmac('sha256', $ts . '.' . $nonce . '.' . $body, $secret);
            $headers[] = 'X-Bridge-Timestamp: ' . $ts;
            $headers[] = 'X-Bridge-Nonce: ' . $nonce;
            $headers[] = 'X-Bridge-Signature: ' . $sig;
        }
        $ch = curl_init($baseUrl . '/api/bridge/shares');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 3,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => $body,
        ]);
        @curl_exec($ch);
        curl_close($ch);
    }
}
