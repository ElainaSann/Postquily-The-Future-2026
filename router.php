<?php

declare(strict_types=1);

$rawUri = $_SERVER['REQUEST_URI'] ?? '/';
// Normalize multiple leading slashes (e.g. //path -> /path)
if (str_starts_with($rawUri, '//')) {
    $cleanUri = '/' . ltrim($rawUri, '/');
    header('Location: ' . $cleanUri, true, 301);
    exit;
}

$uriPath = parse_url($rawUri, PHP_URL_PATH) ?: '/';
$decodedPath = rawurldecode($uriPath);
$rootDir = __DIR__;

// Block sensitive paths and database/log/dot files (mirrors .htaccess rules)
if (
    str_contains($decodedPath, '..')
    || preg_match('#^/(includes|storage|tests)(/|$)#i', $decodedPath) === 1
    || preg_match('#^/(uploads|stickers)/.*\.php$#i', $decodedPath) === 1
    || preg_match('#^/ram(\.php)?$#i', $decodedPath) === 1
    || preg_match('#/\.(?!well-known(/|$))#i', $decodedPath) === 1
    || preg_match('#(^|/)(error_log|\.env(\..*)?)$#i', $decodedPath) === 1
    || preg_match('#\.(db|db-wal|db-shm|sqlite|sqlite3|sqlite-wal|sqlite-shm|log|env|md|yml|yaml|lock|json|ini|bak|py)$#i', $decodedPath) === 1
) {
    http_response_code(403);
    echo '403 Forbidden';
    return true;
}

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

// Rewrite /sitemap.xml -> /sitemap.php
if ($uriPath === '/sitemap.xml') {
    $_SERVER['SCRIPT_NAME'] = '/sitemap.php';
    chdir($rootDir);
    require $rootDir . '/sitemap.php';
    return true;
}

// Rewrite /robots.txt -> /robots.php
if ($uriPath === '/robots.txt') {
    $_SERVER['SCRIPT_NAME'] = '/robots.php';
    chdir($rootDir);
    require $rootDir . '/robots.php';
    return true;
}

// Rewrite /{username}/status/{8charcode} -> /post/index.php?u={username}&code={code}
if (preg_match('#^/([^/]+)/status/([A-Za-z0-9]{8})$#', $uriPath, $m) === 1) {
    $_GET['u'] = urldecode($m[1]);
    $_GET['code'] = $m[2];
    $_SERVER['SCRIPT_NAME'] = '/post/index.php';
    chdir($rootDir . '/post');
    require $rootDir . '/post/index.php';
    return true;
}

// Rewrite /post/{8charcode} -> /post/index.php?code={code}
if (preg_match('#^/post/([A-Za-z0-9]{8})$#', $uriPath, $m) === 1) {
    $_GET['code'] = $m[1];
    $_SERVER['SCRIPT_NAME'] = '/post/index.php';
    chdir($rootDir . '/post');
    require $rootDir . '/post/index.php';
    return true;
}

// Rewrite /profile/{username} -> /profile/index.php?u={username}
if (preg_match('#^/profile/([^/]+)$#', $uriPath, $m) === 1 && $m[1] !== 'index.php') {
    $_GET['u'] = urldecode($m[1]);
    $_SERVER['SCRIPT_NAME'] = '/profile/index.php';
    chdir($rootDir . '/profile');
    require $rootDir . '/profile/index.php';
    return true;
}

// Rewrite /factions/{slug} -> /factions/view.php?slug={slug}
if (preg_match('#^/factions/([^/]+)$#', $uriPath, $m) === 1 && !in_array($m[1], ['index.php', 'view.php'], true)) {
    $_GET['slug'] = urldecode($m[1]);
    $_SERVER['SCRIPT_NAME'] = '/factions/view.php';
    chdir($rootDir . '/factions');
    require $rootDir . '/factions/view.php';
    return true;
}

$cleanTarget = $rootDir . $uriPath;
if ($uriPath !== '/' && is_file($cleanTarget)) {
    $ext = strtolower(pathinfo($cleanTarget, PATHINFO_EXTENSION));
    if ($ext === 'php') {
        chdir(dirname($cleanTarget));
        require $cleanTarget;
        return true;
    }
    return false;
}

// Trailing slash or directory -> index.php
$dirTarget = rtrim($cleanTarget, '/') . '/index.php';
if (is_file($dirTarget)) {
    chdir(dirname($dirTarget));
    require $dirTarget;
    return true;
}

// Clean URL -> .php (e.g. /avatar -> /avatar.php)
$phpFile = rtrim($cleanTarget, '/') . '.php';
if ($uriPath !== '/' && is_file($phpFile)) {
    chdir(dirname($phpFile));
    require $phpFile;
    return true;
}

http_response_code(404);
echo '404 Not Found';
return true;
