<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "CLI only.\n";
    exit(1);
}

$rootPath = dirname(__DIR__);
$options = getopt('', ['dry-run', 'verify', 'keep:', 'help']);

if (isset($options['help'])) {
    echo "Usage: php scripts/backup_sqlite.php [--dry-run] [--verify] [--keep=7]\n";
    exit(0);
}

$dryRun = array_key_exists('dry-run', $options);
$keepSets = isset($options['keep']) ? max(1, (int) $options['keep']) : 7;

$databases = [
    'data.db' => $rootPath . '/data.db',
    'analytic_data.db' => $rootPath . '/analytic_data.db',
    'stiker.db' => $rootPath . '/stiker.db',
];

$backupRoot = $rootPath . '/storage/backups';
$timestampDirName = gmdate('Ymd_His');
$targetDir = $backupRoot . '/' . $timestampDirName;
$sqliteBin = findSqlite3Binary();

echo sprintf(
    "[%s] Postquily SQLite WAL-safe backup (%s, keep=%d)\n",
    gmdate('c'),
    $dryRun ? 'DRY-RUN' : 'LIVE',
    $keepSets
);

if ($sqliteBin === null && !class_exists('SQLite3')) {
    fwrite(STDERR, "ERROR: Neither /usr/bin/sqlite3 nor PHP SQLite3 extension is available.\n");
    exit(1);
}

if (!$dryRun) {
    if (!is_dir($targetDir) && !mkdir($targetDir, 0750, true) && !is_dir($targetDir)) {
        fwrite(STDERR, "ERROR: Failed to create backup directory: {$targetDir}\n");
        exit(1);
    }
} else {
    echo "  Would create directory: {$targetDir}\n";
}

$hasError = false;

foreach ($databases as $label => $sourcePath) {
    if (!is_file($sourcePath)) {
        fwrite(STDERR, "ERROR: Source database missing: {$sourcePath}\n");
        $hasError = true;
        continue;
    }

    $destPath = $targetDir . '/' . $label;

    if ($dryRun) {
        $size = filesize($sourcePath);
        echo sprintf("  [DRY-RUN] Would backup %s (%d bytes) -> %s\n", $label, $size === false ? 0 : $size, $destPath);
        echo sprintf("  [DRY-RUN] Would run PRAGMA integrity_check on %s\n", $destPath);
        continue;
    }

    $ok = performWalSafeBackup($sourcePath, $destPath, $sqliteBin);
    if (!$ok || !is_file($destPath)) {
        fwrite(STDERR, "ERROR: Backup failed for {$label}\n");
        $hasError = true;
        continue;
    }

    $backupSize = filesize($destPath);
    if ($backupSize === false || $backupSize <= 0) {
        fwrite(STDERR, "ERROR: Backup file is empty for {$label}\n");
        $hasError = true;
        continue;
    }

    $integrity = verifySqliteIntegrity($destPath, $sqliteBin);
    if ($integrity !== 'ok') {
        fwrite(STDERR, "ERROR: Integrity check failed for {$label}: {$integrity}\n");
        $hasError = true;
        continue;
    }

    echo sprintf("  [OK] %s -> %s (%d bytes, integrity_check=ok)\n", $label, $destPath, $backupSize);
}

$pruned = rotateBackupSets($backupRoot, $keepSets, $dryRun);
if ($dryRun) {
    echo sprintf("  [DRY-RUN] Would prune %d old backup set(s) (keeping latest %d)\n", count($pruned), $keepSets);
} elseif (!empty($pruned)) {
    echo sprintf("  [ROTATE] Pruned %d old backup set(s): %s\n", count($pruned), implode(', ', $pruned));
} else {
    echo sprintf("  [ROTATE] Retention OK (<= %d backup sets)\n", $keepSets);
}

if ($hasError) {
    fwrite(STDERR, "Backup completed with errors.\n");
    exit(1);
}

echo "Backup completed successfully.\n";
exit(0);

function findSqlite3Binary(): ?string
{
    foreach (['/usr/bin/sqlite3', '/usr/local/bin/sqlite3'] as $candidate) {
        if (is_file($candidate) && is_executable($candidate)) {
            return $candidate;
        }
    }
    $resolved = trim((string) @shell_exec('command -v sqlite3 2>/dev/null'));
    if ($resolved !== '' && is_file($resolved) && is_executable($resolved)) {
        return $resolved;
    }
    return null;
}

function performWalSafeBackup(string $sourcePath, string $destPath, ?string $sqliteBin): bool
{
    if (is_file($destPath)) {
        @unlink($destPath);
    }

    if ($sqliteBin !== null) {
        $dotBackupArg = '.backup ' . str_replace("'", "''", $destPath);
        $cmd = escapeshellarg($sqliteBin)
            . ' -cmd ' . escapeshellarg('.timeout 5000')
            . ' ' . escapeshellarg($sourcePath)
            . ' ' . escapeshellarg($dotBackupArg)
            . ' 2>&1';
        $output = [];
        $code = 1;
        exec($cmd, $output, $code);
        if ($code === 0 && is_file($destPath) && filesize($destPath) > 0) {
            return true;
        }
    }

    if (class_exists('SQLite3')) {
        try {
            $conn = new SQLite3($sourcePath, SQLITE3_OPEN_READONLY);
            $conn->busyTimeout(5000);
            $sql = "VACUUM INTO '" . SQLite3::escapeString($destPath) . "'";
            $conn->exec($sql);
            $conn->close();
            return is_file($destPath) && filesize($destPath) > 0;
        } catch (Throwable $e) {
            fwrite(STDERR, "SQLite3 backup error: " . $e->getMessage() . "\n");
        }
    }

    return false;
}

function verifySqliteIntegrity(string $dbPath, ?string $sqliteBin): string
{
    if ($sqliteBin !== null) {
        $cmd = escapeshellarg($sqliteBin)
            . ' -readonly '
            . escapeshellarg($dbPath)
            . ' ' . escapeshellarg('PRAGMA integrity_check;')
            . ' 2>&1';
        $output = [];
        $code = 1;
        exec($cmd, $output, $code);
        if ($code !== 0) {
            return 'cli_exit_' . $code . ': ' . implode(' | ', $output);
        }
        return strtolower(trim(implode("\n", $output)));
    }

    if (class_exists('SQLite3')) {
        try {
            $conn = new SQLite3($dbPath, SQLITE3_OPEN_READONLY);
            $conn->busyTimeout(3000);
            $res = (string) $conn->querySingle('PRAGMA integrity_check');
            $conn->close();
            return strtolower(trim($res));
        } catch (Throwable $e) {
            return 'sqlite3_error: ' . $e->getMessage();
        }
    }

    return 'no_verifier';
}

/**
 * @return array<int, string>
 */
function rotateBackupSets(string $backupRoot, int $keepSets, bool $dryRun): array
{
    if (!is_dir($backupRoot)) {
        return [];
    }

    $entries = scandir($backupRoot);
    if (!is_array($entries)) {
        return [];
    }

    $sets = [];
    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        if (preg_match('/^\d{8}_\d{6}$/', $entry) === 1 && is_dir($backupRoot . '/' . $entry)) {
            $sets[] = $entry;
        }
    }

    rsort($sets, SORT_STRING);
    $toDelete = array_slice($sets, $keepSets);

    foreach ($toDelete as $dirName) {
        $fullDir = $backupRoot . '/' . $dirName;
        if (!$dryRun) {
            removeDirectoryRecursive($fullDir);
        }
    }

    return $toDelete;
}

function removeDirectoryRecursive(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = scandir($dir);
    if (!is_array($items)) {
        return;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        if (is_dir($path)) {
            removeDirectoryRecursive($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}
