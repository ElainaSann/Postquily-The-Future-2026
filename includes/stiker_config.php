<?php

define('STIKER_DB', ROOT . '/stiker.db');
define('STIKER_DIR', ROOT . '/stickers/');
define('STIKER_MAX_SIZE', 1024 * 1024);
define('STIKER_ALLOWED', ['image/gif']);

if (!is_dir(STIKER_DIR)) {
    mkdir(STIKER_DIR, 0755, true);
}
$stikerStorageDir = defined('STORAGE_DIR') ? STORAGE_DIR : (ROOT . '/storage');
if (!is_dir($stikerStorageDir)) {
    mkdir($stikerStorageDir, 0755, true);
}

$stiker_db = new SQLite3(STIKER_DB);
$stiker_db->busyTimeout(3000);
$stiker_db->exec('PRAGMA journal_mode=WAL');

$stikerStamp = $stikerStorageDir . '/stiker_v1.stamp';
$stikerNeedsInit = function_exists('needsSchemaInit')
    ? needsSchemaInit($stiker_db, STIKER_DB, $stikerStamp, 'stickers')
    : (!is_file($stikerStamp) || !is_file(STIKER_DB) || filesize(STIKER_DB) === 0 || empty($stiker_db->querySingle("SELECT 1 FROM sqlite_master WHERE type='table' AND name='stickers' LIMIT 1")));

if ($stikerNeedsInit) {
    $stiker_db->exec('CREATE TABLE IF NOT EXISTS stickers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER,
        file_path TEXT,
        name TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )');
    @file_put_contents($stikerStamp, date('c') . "\n", LOCK_EX);
}

function addColumnIfMissingStiker(SQLite3 $db, string $table, string $col, string $def): void {
    if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table) !== 1 || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $col) !== 1) {
        return;
    }
    $sql = "PRAGMA table_info($table)";
    $res = $db->query($sql);
    while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
        if ($row['name'] === $col) return;
    }
    $sql = "ALTER TABLE $table ADD COLUMN $col $def";
    $db->exec($sql);
}

function getUserStickers(SQLite3 $db, int $userId, bool $gifOnly = true): array {
    $sql = $gifOnly
        ? "SELECT * FROM stickers WHERE user_id = :uid AND LOWER(file_path) LIKE '%.gif' ORDER BY created_at DESC"
        : "SELECT * FROM stickers WHERE user_id = :uid ORDER BY created_at DESC";
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $res = $stmt->execute();
    $stickers = [];
    while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
        $stickers[] = $row;
    }
    return $stickers;
}

function getMonthlyStickerUsage(SQLite3 $db, int $userId, ?string $yearMonth = null): int {
    $ym = $yearMonth ?? gmdate('Y-m');
    $stmt = $db->prepare("SELECT COUNT(*) FROM stickers WHERE user_id = :uid AND strftime('%Y-%m', created_at) = :ym");
    $stmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $stmt->bindValue(':ym', $ym, SQLITE3_TEXT);
    return (int)$stmt->execute()->fetchArray(SQLITE3_NUM)[0];
}

function userOwnsSticker(SQLite3 $db, int $userId, string $filePath, bool $gifOnly = true): bool {
    $clean = ltrim(trim($filePath), '/');
    if ($userId <= 0 || $clean === '' || !str_starts_with($clean, 'stickers/') || str_contains($clean, '..')) {
        return false;
    }
    if ($gifOnly && strtolower(pathinfo($clean, PATHINFO_EXTENSION)) !== 'gif') {
        return false;
    }
    if (!is_file(ROOT . '/' . $clean)) {
        return false;
    }
    $stmt = $db->prepare('SELECT id FROM stickers WHERE user_id = :uid AND file_path = :p LIMIT 1');
    $stmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $stmt->bindValue(':p', $clean, SQLITE3_TEXT);
    return (bool)$stmt->execute()->fetchArray(SQLITE3_ASSOC);
}

function uploadSticker(SQLite3 $db, array $file, int $userId, string $name, int $monthlyLimit = 10): array {
    $result = ['success' => false, 'path' => '', 'error' => ''];

    $usedThisMonth = getMonthlyStickerUsage($db, $userId);
    if ($monthlyLimit > 0 && $usedThisMonth >= $monthlyLimit) {
        $result['error'] = "Kuota stiker bulan ini penuh ({$usedThisMonth}/{$monthlyLimit}). Upgrade membership untuk kuota lebih besar.";
        return $result;
    }
    
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $result['error'] = 'Upload failed';
        return $result;
    }

    if (function_exists('validateImageUploadFilename')) {
        $nameCheck = validateImageUploadFilename((string)($file['name'] ?? ''), ['gif']);
        if (!$nameCheck['valid']) {
            $result['error'] = 'Stiker hanya menerima file GIF (.gif) yang valid.';
            return $result;
        }
    }

    $tmpName = (string)($file['tmp_name'] ?? '');
    $isCli = php_sapi_name() === 'cli';
    if ($tmpName === '' || (!$isCli && !is_uploaded_file($tmpName)) || !is_file($tmpName)) {
        $result['error'] = 'Invalid uploaded file';
        return $result;
    }

    $actualSize = @filesize($tmpName);
    if ($actualSize === false || $actualSize <= 0 || $actualSize > STIKER_MAX_SIZE || (($file['size'] ?? 0) > STIKER_MAX_SIZE)) {
        $result['error'] = 'Ukuran file stiker GIF maksimal 1 MB.';
        return $result;
    }

    $meta = function_exists('detectVerifiedImageMeta')
        ? detectVerifiedImageMeta($tmpName)
        : ['valid' => getFileMimeType($tmpName) === 'image/gif', 'mime' => getFileMimeType($tmpName)];

    if (empty($meta['valid']) || $meta['mime'] !== 'image/gif' || !in_array($meta['mime'], STIKER_ALLOWED, true)) {
        $result['error'] = 'Stiker hanya menerima file GIF (.gif) asli.';
        return $result;
    }

    if (function_exists('imagecreatefromgif')) {
        $gifRes = @imagecreatefromgif($tmpName);
        if (!$gifRes) {
            $result['error'] = 'File GIF stiker rusak atau tidak valid.';
            return $result;
        }
        imagedestroy($gifRes);
    }
    $rawGif = @file_get_contents($tmpName);
    if (!is_string($rawGif) || stripos($rawGif, '<?php') !== false || str_contains($rawGif, '<?=')) {
        $result['error'] = 'File GIF ditolak karena mengandung konten mencurigakan.';
        return $result;
    }
    
    $extension = 'gif';
    
    $filename = $userId . '_' . bin2hex(random_bytes(8)) . '.' . $extension;
    $targetPath = STIKER_DIR . $filename;
    
    $moved = ($isCli && !is_uploaded_file($tmpName))
        ? @copy($tmpName, $targetPath)
        : @move_uploaded_file($tmpName, $targetPath);
    if ($moved) {
        $stmt = $db->prepare('INSERT INTO stickers (user_id, file_path, name) VALUES (:uid, :path, :name)');
        $stmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
        $stmt->bindValue(':path', 'stickers/' . $filename);
        $stmt->bindValue(':name', $name ?: 'Sticker');
        $stmt->execute();
        
        $result['success'] = true;
        $result['path'] = 'stickers/' . $filename;
    } else {
        $result['error'] = 'Failed to save file';
    }
    
    return $result;
}

function deleteSticker(SQLite3 $db, int $stickerId, int $userId): bool {
    $stmt = $db->prepare('SELECT file_path FROM stickers WHERE id = :id AND user_id = :uid');
    $stmt->bindValue(':id', $stickerId, SQLITE3_INTEGER);
    $stmt->bindValue(':uid', $userId, SQLITE3_INTEGER);
    $row = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    
    if ($row) {
        $filePath = ROOT . '/' . $row['file_path'];
        if (file_exists($filePath)) {
            @unlink($filePath);
        }
        $delStmt = $db->prepare('DELETE FROM stickers WHERE id = :id');
        $delStmt->bindValue(':id', $stickerId, SQLITE3_INTEGER);
        $delStmt->execute();
        return true;
    }
    return false;
}
