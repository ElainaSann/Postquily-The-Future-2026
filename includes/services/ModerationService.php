<?php
/**
 * ModerationService: Role authorization checks, content moderation,
 * profanity filtering, moderation quotas, violations, bans, and appeals.
 */

function isSuperAdmin(): bool {
    return isset($_SESSION['role']) && $_SESSION['role'] === 'superadmin';
}

function isAdmin(): bool {
    return isset($_SESSION['role']) && in_array($_SESSION['role'], ['admin', 'superadmin', 'developer']);
}

function isDeveloper(): bool {
    $role = strtolower(trim((string)($_SESSION['role'] ?? '')));
    $user = strtolower(trim((string)($_SESSION['username'] ?? '')));
    return $role === 'developer' || in_array($user, ['silo', 'rizal'], true) || $role === 'superadmin';
}

function isModeratorOrAdmin(?string $role = null): bool {
    $r = strtolower(trim((string)($role ?? ($_SESSION['role'] ?? ''))));
    return in_array($r, ['admin', 'superadmin', 'developer', 'moderator', 'super'], true);
}

function canDisplayModDeleteButton(int $viewerId, string $viewerRole, int $ownerId, string $ownerRole): bool {
    if ($viewerId <= 0) {
        return false;
    }
    if ($viewerId === $ownerId) {
        return true;
    }
    $vr = strtolower(trim($viewerRole));
    $or = strtolower(trim($ownerRole));
    if (in_array($vr, ['admin', 'superadmin', 'developer'], true)) {
        return true;
    }
    if (in_array($vr, ['moderator', 'super'], true)) {
        return !in_array($or, ['admin', 'superadmin', 'developer', 'moderator', 'super'], true);
    }
    return false;
}

function checkAndConsumeModerationPermission(
    SQLite3 $db,
    int $actorId,
    int $targetOwnerId,
    string $targetOwnerRole,
    string $targetType,
    int $targetId,
    int $perModDailyLimit = 3,
    int $globalDailyLimit = 150
): array {
    if ($actorId <= 0) {
        return ['allowed' => false, 'status' => 'error', 'http' => 401, 'error' => 'Login diperlukan.'];
    }
    $actorStmt = $db->prepare('SELECT role, is_active FROM users WHERE id = :id LIMIT 1');
    $actorStmt->bindValue(':id', $actorId, SQLITE3_INTEGER);
    $actorRes = $actorStmt->execute();
    $actorRow = $actorRes ? $actorRes->fetchArray(SQLITE3_ASSOC) : false;
    if (!$actorRow || (int)($actorRow['is_active'] ?? 0) !== 1) {
        return ['allowed' => false, 'status' => 'forbidden', 'http' => 403, 'error' => 'Akun tidak aktif.'];
    }
    $actorRole = strtolower(trim((string)($actorRow['role'] ?? 'user')));

    // Self-delete is always allowed and never consumes moderation quota
    if ($actorId === $targetOwnerId) {
        return ['allowed' => true, 'status' => 'ok', 'http' => 200, 'error' => '', 'is_self' => true];
    }

    if (in_array($actorRole, ['admin', 'superadmin', 'developer'], true)) {
        return ['allowed' => true, 'status' => 'ok', 'http' => 200, 'error' => '', 'is_self' => false];
    }

    if (!in_array($actorRole, ['moderator', 'super'], true)) {
        return ['allowed' => false, 'status' => 'forbidden', 'http' => 403, 'error' => 'Tidak memiliki izin menghapus konten ini.'];
    }

    $ownerR = strtolower(trim($targetOwnerRole));
    if (in_array($ownerR, ['admin', 'superadmin', 'developer', 'moderator', 'super'], true)) {
        return ['allowed' => false, 'status' => 'forbidden', 'http' => 403, 'error' => 'Moderator/Super tidak dapat menghapus konten milik Admin, Moderator, atau sesama Super.'];
    }

    $todayUtc = gmdate('Y-m-d');
    $modCountStmt = $db->prepare("SELECT COUNT(*) FROM moderation_logs WHERE actor_id = :aid AND substr(created_at, 1, 10) = :d");
    $modCountStmt->bindValue(':aid', $actorId, SQLITE3_INTEGER);
    $modCountStmt->bindValue(':d', $todayUtc, SQLITE3_TEXT);
    $modCountToday = (int)$modCountStmt->execute()->fetchArray(SQLITE3_NUM)[0];
    if ($modCountToday >= $perModDailyLimit) {
        return ['allowed' => false, 'status' => 'limit', 'http' => 429, 'error' => "Batas moderasi harian tercapai ({$modCountToday}/{$perModDailyLimit} hapus per hari)."];
    }

    $globalStmt = $db->prepare("SELECT COUNT(*) FROM moderation_logs WHERE actor_role IN ('moderator', 'super') AND substr(created_at, 1, 10) = :d");
    $globalStmt->bindValue(':d', $todayUtc, SQLITE3_TEXT);
    $globalToday = (int)$globalStmt->execute()->fetchArray(SQLITE3_NUM)[0];
    if ($globalToday >= $globalDailyLimit) {
        return ['allowed' => false, 'status' => 'limit', 'http' => 429, 'error' => "Batas moderasi harian global ({$globalDailyLimit}/hari) telah tercapai."];
    }

    $logStmt = $db->prepare('INSERT INTO moderation_logs (actor_id, actor_role, target_type, target_id, target_owner_id, created_at) VALUES (:aid, :ar, :tt, :tid, :oid, :ts)');
    $logStmt->bindValue(':aid', $actorId, SQLITE3_INTEGER);
    $logStmt->bindValue(':ar', $actorRole, SQLITE3_TEXT);
    $logStmt->bindValue(':tt', $targetType, SQLITE3_TEXT);
    $logStmt->bindValue(':tid', $targetId, SQLITE3_INTEGER);
    $logStmt->bindValue(':oid', $targetOwnerId, SQLITE3_INTEGER);
    $logStmt->bindValue(':ts', gmdate('Y-m-d H:i:s'), SQLITE3_TEXT);
    $logStmt->execute();

    return ['allowed' => true, 'status' => 'ok', 'http' => 200, 'error' => '', 'is_self' => false];
}

function censorMessage(string $text): array {
    $bad_words = ['anjing','goblok','ngentod','asu','kontol','bajingan','babi','bangsat','keparat','tai','tolol','idiot','brengsek','setan','sialan'];
    $has_bad_word = false;
    foreach ($bad_words as $word) {
        if (stripos($text, $word) !== false) {
            $text = preg_replace('/' . preg_quote($word, '/') . '/i', str_repeat('*', strlen($word)), $text);
            $has_bad_word = true;
        }
    }
    return ['text' => $text, 'violation' => $has_bad_word];
}

function checkContentModeration(SQLite3 $db, int $userId, string $content): array {
    $bad_words = ['anjing','goblok','ngentod','asu','kontol','bajingan','babi','bangsat','keparat','tai','tolol','idiot','brengsek','setan','sialan','memek','pepek','kotek','jablay','ngewe','ngentot','gembel','crot','syrng','colmek','jilbab','kontol','peler'];
    $has_bad_word = false;
    $found_words = [];
    $text_lower = strtolower($content);

    foreach ($bad_words as $word) {
        if (stripos($text_lower, $word) !== false) {
            $has_bad_word = true;
            $found_words[] = $word;
        }
    }

    if ($has_bad_word) {
        $stmt = $db->prepare('SELECT violation_count FROM users WHERE id = :id');
        $stmt->bindValue(':id', $userId, SQLITE3_INTEGER);
        $result = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
        $current_count = $result ? (int)$result['violation_count'] : 0;
        $new_count = $current_count + 1;

        $update = $db->prepare('UPDATE users SET violation_count = :c WHERE id = :id');
        $update->bindValue(':c', $new_count, SQLITE3_INTEGER);
        $update->bindValue(':id', $userId, SQLITE3_INTEGER);
        $update->execute();

        if ($new_count >= 3) {
            $ban_time = date('Y-m-d H:i:s');
            $ban_stmt = $db->prepare('UPDATE users SET is_active = 0, banned_at = :bt, ban_reason = :br WHERE id = :id');
            $ban_stmt->bindValue(':bt', $ban_time);
            $ban_stmt->bindValue(':br', 'Violated content policy ' . $new_count . ' times. Inappropriate words found: ' . implode(', ', $found_words));
            $ban_stmt->bindValue(':id', $userId, SQLITE3_INTEGER);
            $ban_stmt->execute();

            return [
                'allowed' => false,
                'banned' => true,
                'violation_count' => $new_count,
                'message' => 'Your account has been temporarily suspended due to violating our content policy. You have received ' . $new_count . ' violations. You may submit an appeal.'
            ];
        }

        return [
            'allowed' => true,
            'banned' => false,
            'violation_count' => $new_count,
            'message' => 'Warning: Your post contains inappropriate language. This is violation ' . $new_count . '/3. After 3 violations, your account will be suspended.',
            'censored' => true
        ];
    }

    return ['allowed' => true, 'banned' => false, 'violation_count' => 0, 'message' => ''];
}

function submitAppeal(SQLite3 $db, int $userId, string $reason): bool {
    $exStmt = $db->prepare("SELECT id FROM appeals WHERE user_id = :u AND status = 'pending' LIMIT 1");
    $exStmt->bindValue(':u', $userId, SQLITE3_INTEGER);
    $existing = $exStmt->execute()->fetchArray(SQLITE3_NUM);
    if ($existing) {
        return false;
    }

    $stmt = $db->prepare('INSERT INTO appeals (user_id, reason) VALUES (:u, :r)');
    $stmt->bindValue(':u', $userId, SQLITE3_INTEGER);
    $stmt->bindValue(':r', $reason);
    $stmt->execute();

    return true;
}

function processAppeal(SQLite3 $db, int $appealId, string $action, string $adminNote = ''): bool {
    $stmt = $db->prepare('SELECT user_id FROM appeals WHERE id = :id');
    $stmt->bindValue(':id', $appealId, SQLITE3_INTEGER);
    $result = $stmt->execute()->fetchArray(SQLITE3_ASSOC);

    if (!$result) return false;

    $userId = (int)$result['user_id'];

    if ($action === 'approve') {
        $update = $db->prepare('UPDATE users SET is_active = 1, violation_count = 0 WHERE id = :id');
        $update->bindValue(':id', $userId, SQLITE3_INTEGER);
        $update->execute();
    } elseif ($action === 'permanent') {
        $update = $db->prepare('UPDATE users SET is_active = 0, is_permanent_ban = 1, ban_reason = :br WHERE id = :id');
        $update->bindValue(':br', $adminNote ?: 'Permanently banned by admin');
        $update->bindValue(':id', $userId, SQLITE3_INTEGER);
        $update->execute();
    }

    $appeal_update = $db->prepare('UPDATE appeals SET status = :s, admin_note = :an, processed_at = :pa WHERE id = :id');
    $appeal_update->bindValue(':s', $action === 'approve' ? 'approved' : 'rejected');
    $appeal_update->bindValue(':an', $adminNote);
    $appeal_update->bindValue(':pa', date('Y-m-d H:i:s'));
    $appeal_update->bindValue(':id', $appealId, SQLITE3_INTEGER);
    $appeal_update->execute();

    return true;
}
