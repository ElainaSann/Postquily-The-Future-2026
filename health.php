<?php

declare(strict_types=1);

$rootDir = __DIR__;
$hasSqlite3Ext = class_exists('SQLite3');

/**
 * Probe a SQLite file using the sqlite3 CLI binary when the PHP extension is absent.
 */
function healthProbeViaCli(string $filePath, string $sql = 'SELECT 1;'): ?bool
{
    $cliBin = '/usr/bin/sqlite3';
    if (!is_file($cliBin) || !is_executable($cliBin) || !is_file($filePath) || !is_readable($filePath)) {
        return null;
    }

    $cmd = escapeshellarg($cliBin)
        . ' -readonly '
        . escapeshellarg($filePath)
        . ' '
        . escapeshellarg($sql)
        . ' 2>/dev/null';
    $output = [];
    $exitCode = 1;
    @exec($cmd, $output, $exitCode);
    return $exitCode === 0 && !empty($output);
}

/**
 * Check a SQLite database file without leaking filesystem paths.
 *
 * @return array<string, mixed>
 */
function healthCheckDatabase(string $filePath, ?object $conn = null, bool $requireWritable = true): array
{
    $exists = is_file($filePath);
    $readable = $exists && is_readable($filePath);
    $writable = $exists && is_writable($filePath);
    $dirWritable = is_writable(dirname($filePath));
    $queryOk = null;

    if ($conn instanceof SQLite3) {
        try {
            $res = $conn->querySingle('SELECT 1');
            $queryOk = ((int) $res === 1);
        } catch (Throwable) {
            $queryOk = false;
        }
    } elseif (!class_exists('SQLite3') && $readable) {
        $queryOk = healthProbeViaCli($filePath, 'SELECT 1;');
    }

    $writableOk = !$requireWritable || ($writable && $dirWritable);
    $ok = $exists && $readable && $writableOk && ($queryOk === true);

    return [
        'ok' => $ok,
        'readable' => $readable,
        'writable' => $writable && $dirWritable,
        'query_ok' => $queryOk,
        'driver_loaded' => class_exists('SQLite3'),
    ];
}

/**
 * Fallback bridge DB discovery when PHP SQLite3 extension is absent in CLI.
 */
function healthDiscoverBridgePathCli(string $appRoot): ?string
{
    $envPath = trim((string) (getenv('LAMANKITA_BRIDGE_DB') ?: ''));
    if ($envPath !== '' && is_file($envPath) && is_readable($envPath)) {
        return $envPath;
    }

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
            foreach ($matches as $match) {
                $candidates[$match] = true;
            }
        }
    }

    $paths = array_keys($candidates);
    usort($paths, static function (string $a, string $b): int {
        $aScore = (stripos(basename($a), 'bridge') !== false ? 0 : 1);
        $bScore = (stripos(basename($b), 'bridge') !== false ? 0 : 1);
        return $aScore <=> $bScore ?: strcmp($a, $b);
    });

    foreach ($paths as $candidate) {
        if (!is_file($candidate) || !is_readable($candidate) || filesize($candidate) === 0) {
            continue;
        }
        if (healthProbeViaCli($candidate, "SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name IN ('dining_places','place_shares');") === true) {
            return $candidate;
        }
    }

    return null;
}

$initError = false;
$db = null;
$analytics_db = null;
$stiker_db = null;

if ($hasSqlite3Ext) {
    try {
        require_once $rootDir . '/includes/config.php';
        require_once $rootDir . '/includes/stiker_config.php';
        if (is_file($rootDir . '/includes/laman_bridge.php')) {
            require_once $rootDir . '/includes/laman_bridge.php';
        }
    } catch (Throwable) {
        $initError = true;
    }
}

$storagePath = defined('STORAGE_DIR') ? (string) STORAGE_DIR : ($rootDir . '/storage');
$storageExists = is_dir($storagePath);
$storageWritable = $storageExists && is_writable($storagePath);

$dataCheck = healthCheckDatabase($rootDir . '/data.db', $db instanceof SQLite3 ? $db : null, true);
$analyticsCheck = healthCheckDatabase($rootDir . '/analytic_data.db', $analytics_db instanceof SQLite3 ? $analytics_db : null, true);
$stikerCheck = healthCheckDatabase($rootDir . '/stiker.db', $stiker_db instanceof SQLite3 ? $stiker_db : null, true);

$bridgeCheck = [
    'ok' => false,
    'available' => false,
    'readable' => false,
    'query_ok' => null,
    'driver_loaded' => $hasSqlite3Ext,
];

if ($hasSqlite3Ext && function_exists('discoverLamanBridgeDbPath') && function_exists('openLamanBridgeDb')) {
    $bridgePath = discoverLamanBridgeDbPath($db instanceof SQLite3 ? $db : null);
    if (is_string($bridgePath) && $bridgePath !== '') {
        $bridgeHandle = openLamanBridgeDb(false, $db instanceof SQLite3 ? $db : null);
        if ($bridgeHandle instanceof SQLite3) {
            try {
                $cnt = $bridgeHandle->querySingle('SELECT COUNT(*) FROM dining_places');
                $bridgeOk = is_numeric($cnt);
            } catch (Throwable) {
                $bridgeOk = false;
            } finally {
                $bridgeHandle->close();
            }
            $bridgeCheck = [
                'ok' => $bridgeOk,
                'available' => true,
                'readable' => is_readable($bridgePath),
                'query_ok' => $bridgeOk,
                'driver_loaded' => true,
            ];
        }
    }
} elseif (!$hasSqlite3Ext) {
    $bridgePath = healthDiscoverBridgePathCli($rootDir);
    if (is_string($bridgePath) && $bridgePath !== '') {
        $bridgeProbe = healthProbeViaCli($bridgePath, 'SELECT COUNT(*) FROM dining_places;');
        $bridgeCheck = [
            'ok' => false,
            'available' => is_readable($bridgePath),
            'readable' => is_readable($bridgePath),
            'query_ok' => $bridgeProbe,
            'driver_loaded' => false,
        ];
    }
}

if (!$hasSqlite3Ext) {
    $dataCheck['ok'] = false;
    $analyticsCheck['ok'] = false;
    $stikerCheck['ok'] = false;
}

$storageCheck = [
    'ok' => $storageExists && $storageWritable,
    'writable' => $storageWritable,
];

$checks = [
    'data_db' => $dataCheck,
    'analytic_data_db' => $analyticsCheck,
    'stiker_db' => $stikerCheck,
    'storage' => $storageCheck,
    'bridge_db' => $bridgeCheck,
    'sqlite3_extension' => $hasSqlite3Ext,
];

$allOk = !$initError
    && $hasSqlite3Ext
    && $dataCheck['ok']
    && $analyticsCheck['ok']
    && $stikerCheck['ok']
    && $storageCheck['ok']
    && $bridgeCheck['ok'];

$statusCode = $allOk ? 200 : 503;

if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code($statusCode);
}

echo json_encode([
    'status' => $allOk ? 'ok' : 'degraded',
    'timestamp' => gmdate('c'),
    'checks' => $checks,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
