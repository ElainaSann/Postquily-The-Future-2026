<?php
declare(strict_types=1);

/**
 * TierFeaturesService: Implementation of the 7 tiered creator/social features:
 * 1) Post character & thread limits
 * 2) Edit post windows, drafts & scheduled publishing
 * 3) Pinned posts on profile (Free 1, Basic 3, Medium 5, Super 10)
 * 4) Creator views, profile visits, 7d/30d trends & link CTR analytics
 * 5) Profile customization (Banner free for all, Accent Basic+, Badge toggle Medium+, Avatar GIF & Mood Pill Super)
 * 6) Multi-image gallery & poll expiry/option caps
 * 7) Bookmark folders, keyword muting, DM mutual-only privacy & hidden read receipts
 */

function pqStrLen(string $s): int {
    return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
}

function normalizeHexColor(?string $color): string {
    $c = trim((string)$color);
    if ($c === '') {
        return '';
    }
    return preg_match('/^#[0-9a-fA-F]{6}$/', $c) === 1 ? strtolower($c) : '';
}

function publishDueScheduledPosts(SQLite3 $db): void {
    static $checked = null;
    if ($checked === null) {
        $checked = new WeakMap();
    }
    if (isset($checked[$db])) {
        return;
    }
    $checked[$db] = true;

    $hasStatusCol = false;
    $cols = @$db->query('PRAGMA table_info(posts)');
    if ($cols) {
        while ($c = $cols->fetchArray(SQLITE3_ASSOC)) {
            if (($c['name'] ?? '') === 'status') {
                $hasStatusCol = true;
                break;
            }
        }
    }
    if (!$hasStatusCol) {
        return;
    }

    $nowUtc = gmdate('Y-m-d H:i:s');
    $stmt = $db->prepare("
        UPDATE posts
        SET status = 'published', created_at = :now
        WHERE status = 'scheduled' AND scheduled_at != '' AND scheduled_at <= :cutoff
    ");
    if ($stmt) {
        $stmt->bindValue(':now', $nowUtc, SQLITE3_TEXT);
        $stmt->bindValue(':cutoff', $nowUtc, SQLITE3_TEXT);
        @$stmt->execute();
    }
}

function getPostImagesList(array $post): array {
    $images = [];
    $rawJson = trim((string)($post['images_json'] ?? ''));
    if ($rawJson !== '' && $rawJson !== '[]') {
        $decoded = json_decode($rawJson, true);
        if (is_array($decoded)) {
            foreach ($decoded as $item) {
                $u = trim((string)$item);
                if ($u !== '' && !in_array($u, $images, true)) {
                    $images[] = $u;
                }
            }
        }
    }
    $single = trim((string)($post['image_url'] ?? ''));
    if ($single !== '' && !in_array($single, $images, true)) {
        array_unshift($images, $single);
    }
    return $images;
}

function getUserMutedWords(SQLite3 $db, int $userId): array {
    if ($userId <= 0) {
        return [];
    }
    $stmt = $db->prepare('SELECT muted_words FROM users WHERE id = :id LIMIT 1');
    if (!$stmt) {
        return [];
    }
    $stmt->bindValue(':id', $userId, SQLITE3_INTEGER);
    $row = @$stmt->execute()?->fetchArray(SQLITE3_ASSOC);
    if (!$row) {
        return [];
    }
    $decoded = json_decode((string)($row['muted_words'] ?? '[]'), true);
    if (!is_array($decoded)) {
        return [];
    }
    $clean = [];
    foreach ($decoded as $w) {
        $t = strtolower(trim((string)$w));
        if ($t !== '' && !in_array($t, $clean, true)) {
            $clean[] = $t;
        }
    }
    return $clean;
}

function saveUserMutedWords(SQLite3 $db, int $userId, array $rawWords): array {
    if ($userId <= 0) {
        return ['success' => false, 'error' => 'Login diperlukan.'];
    }
    $perks = getUserTierPerks($db, $userId);
    $limit = (int)($perks['mute_word_limit'] ?? 5);

    $cleaned = [];
    foreach ($rawWords as $w) {
        $word = trim((string)$w);
        if ($word === '') {
            continue;
        }
        $word = function_exists('mb_substr') ? mb_substr($word, 0, 40, 'UTF-8') : substr($word, 0, 40);
        $lower = strtolower($word);
        if (!in_array($lower, $cleaned, true)) {
            $cleaned[] = $lower;
        }
    }

    if ($limit >= 0 && count($cleaned) > $limit) {
        return [
            'success' => false,
            'error' => "Paket kamu maksimal {$limit} kata mute.",
            'limit' => $limit,
        ];
    }

    $stmt = $db->prepare('UPDATE users SET muted_words = :mw WHERE id = :id');
    if (!$stmt) {
        return ['success' => false, 'error' => 'Gagal menyimpan muted words.'];
    }
    $stmt->bindValue(':mw', json_encode(array_values($cleaned)), SQLITE3_TEXT);
    $stmt->bindValue(':id', $userId, SQLITE3_INTEGER);
    $stmt->execute();

    return ['success' => true, 'words' => array_values($cleaned), 'limit' => $limit];
}

function postMatchesMutedWords(array $post, array $mutedWords): bool {
    if (empty($mutedWords)) {
        return false;
    }
    $haystack = strtolower((string)($post['content'] ?? '') . ' ' . (string)($post['link_title'] ?? ''));
    if (trim($haystack) === '') {
        return false;
    }
    foreach ($mutedWords as $kw) {
        if ($kw !== '' && str_contains($haystack, $kw)) {
            return true;
        }
    }
    return false;
}

function filterMutedPosts(SQLite3 $db, int $viewerId, array $rows): array {
    if ($viewerId <= 0 || empty($rows)) {
        return $rows;
    }
    $words = getUserMutedWords($db, $viewerId);
    if (empty($words)) {
        return $rows;
    }
    return array_values(array_filter($rows, static function (array $row) use ($viewerId, $words): bool {
        if ((int)($row['user_id'] ?? 0) === $viewerId) {
            return true;
        }
        return !postMatchesMutedWords($row, $words);
    }));
}

function getUserPinnedPostIds(SQLite3 $db, int $userId): array {
    if ($userId <= 0) {
        return [];
    }
    $stmt = $db->prepare('SELECT post_id FROM pinned_posts WHERE user_id = :u ORDER BY created_at DESC');
    if (!$stmt) {
        return [];
    }
    $stmt->bindValue(':u', $userId, SQLITE3_INTEGER);
    $res = @$stmt->execute();
    if (!$res) {
        return [];
    }
    $ids = [];
    while ($r = $res->fetchArray(SQLITE3_ASSOC)) {
        $ids[] = (int)$r['post_id'];
    }
    return $ids;
}

function togglePinPost(SQLite3 $db, int $userId, int $postId): array {
    if ($userId <= 0 || $postId <= 0) {
        return ['success' => false, 'http' => 400, 'error' => 'Parameter tidak valid.'];
    }
    $pStmt = $db->prepare('SELECT id, user_id, COALESCE(status, "published") AS status FROM posts WHERE id = :id LIMIT 1');
    $pStmt->bindValue(':id', $postId, SQLITE3_INTEGER);
    $post = $pStmt->execute()?->fetchArray(SQLITE3_ASSOC);
    if (!$post) {
        return ['success' => false, 'http' => 404, 'error' => 'Post tidak ditemukan.'];
    }
    if ((int)$post['user_id'] !== $userId) {
        return ['success' => false, 'http' => 403, 'error' => 'Hanya bisa pin postingan milik sendiri.'];
    }
    if ((string)$post['status'] !== 'published') {
        return ['success' => false, 'http' => 400, 'error' => 'Post draft/terjadwal belum bisa di-pin.'];
    }

    $chk = $db->prepare('SELECT id FROM pinned_posts WHERE user_id = :u AND post_id = :p LIMIT 1');
    $chk->bindValue(':u', $userId, SQLITE3_INTEGER);
    $chk->bindValue(':p', $postId, SQLITE3_INTEGER);
    $exists = $chk->execute()?->fetchArray(SQLITE3_ASSOC);

    $perks = getUserTierPerks($db, $userId);
    $limit = max(1, (int)($perks['pin_post_limit'] ?? 1));

    if ($exists) {
        $del = $db->prepare('DELETE FROM pinned_posts WHERE user_id = :u AND post_id = :p');
        $del->bindValue(':u', $userId, SQLITE3_INTEGER);
        $del->bindValue(':p', $postId, SQLITE3_INTEGER);
        $del->execute();
        $ids = getUserPinnedPostIds($db, $userId);
        return ['success' => true, 'pinned' => false, 'count' => count($ids), 'limit' => $limit];
    }

    $currentIds = getUserPinnedPostIds($db, $userId);
    if (count($currentIds) >= $limit) {
        return [
            'success' => false,
            'http' => 403,
            'error' => "Batas pin profil tercapai ({$limit} post untuk tier kamu). Lepas pin lama atau upgrade tier.",
            'count' => count($currentIds),
            'limit' => $limit,
        ];
    }

    $ins = $db->prepare('INSERT INTO pinned_posts (user_id, post_id) VALUES (:u, :p)');
    $ins->bindValue(':u', $userId, SQLITE3_INTEGER);
    $ins->bindValue(':p', $postId, SQLITE3_INTEGER);
    $ins->execute();

    return ['success' => true, 'pinned' => true, 'count' => count($currentIds) + 1, 'limit' => $limit];
}

function getPostEditStatus(SQLite3 $db, int $userId, array $post): array {
    if ($userId <= 0 || (int)($post['user_id'] ?? 0) !== $userId) {
        return ['can_edit' => false, 'reason' => 'not_owner', 'remaining_sec' => 0];
    }
    $perks = getUserTierPerks($db, $userId);
    $windowMin = (int)($perks['edit_window_minutes'] ?? 0);
    if ($windowMin === 0) {
        return ['can_edit' => false, 'reason' => 'tier_locked', 'remaining_sec' => 0];
    }
    if ($windowMin < 0) {
        return ['can_edit' => true, 'reason' => 'unlimited', 'remaining_sec' => null];
    }
    $createdRaw = (string)($post['created_at'] ?? '');
    $createdTs = strtotime($createdRaw . ' UTC');
    if ($createdTs === false) {
        $createdTs = strtotime($createdRaw) ?: time();
    }
    $elapsed = max(0, time() - $createdTs);
    $maxSec = $windowMin * 60;
    if ($elapsed > $maxSec) {
        return ['can_edit' => false, 'reason' => 'window_expired', 'remaining_sec' => 0];
    }
    return ['can_edit' => true, 'reason' => 'ok', 'remaining_sec' => $maxSec - $elapsed];
}

function updatePostContent(SQLite3 $db, int $userId, int $postId, string $newContent): array {
    if ($userId <= 0 || $postId <= 0) {
        return ['success' => false, 'http' => 400, 'error' => 'Parameter tidak valid.'];
    }
    $stmt = $db->prepare('SELECT * FROM posts WHERE id = :id LIMIT 1');
    $stmt->bindValue(':id', $postId, SQLITE3_INTEGER);
    $post = $stmt->execute()?->fetchArray(SQLITE3_ASSOC);
    if (!$post) {
        return ['success' => false, 'http' => 404, 'error' => 'Post tidak ditemukan.'];
    }

    $editState = getPostEditStatus($db, $userId, $post);
    if (!$editState['can_edit']) {
        $msg = match ($editState['reason']) {
            'not_owner' => 'Hanya pemilik post yang bisa mengedit.',
            'tier_locked' => 'Edit post tersedia mulai paket Basic.',
            default => 'Batas waktu edit untuk paket kamu sudah habis.',
        };
        return ['success' => false, 'http' => 403, 'error' => $msg];
    }

    $trimmed = trim($newContent);
    $perks = getUserTierPerks($db, $userId);
    $charLimit = (int)($perks['post_char_limit'] ?? 500);
    if ($charLimit > 0 && pqStrLen($trimmed) > $charLimit) {
        return ['success' => false, 'http' => 400, 'error' => "Maksimal {$charLimit} karakter untuk paket kamu."];
    }

    $hasMediaOrAttach = !empty($post['image_url']) || (!empty($post['images_json']) && $post['images_json'] !== '[]') || !empty($post['sticker_path']) || !empty($post['place_slug']);
    if ($trimmed === '' && !$hasMediaOrAttach) {
        return ['success' => false, 'http' => 400, 'error' => 'Konten post tidak boleh kosong.'];
    }

    if (function_exists('checkContentModeration')) {
        $mod = checkContentModeration($db, $userId, $trimmed);
        if (!$mod['allowed']) {
            return ['success' => false, 'http' => 400, 'error' => $mod['message']];
        }
        if (!empty($mod['censored']) && function_exists('censorMessage')) {
            $trimmed = censorMessage($trimmed)['text'];
        }
    }

    $linkUrl = ''; $linkTitle = ''; $linkDescription = ''; $linkImage = '';
    if (function_exists('extractFirstUrl') && function_exists('fetchLinkMeta')) {
        $firstUrl = extractFirstUrl($trimmed);
        if ($firstUrl !== '') {
            $meta = fetchLinkMeta($firstUrl);
            $linkUrl = $meta['url'];
            $linkTitle = $meta['title'];
            $linkDescription = $meta['description'];
            $linkImage = $meta['image'];
        }
    }

    $nowUtc = gmdate('Y-m-d H:i:s');
    $extraQaSql = '';
    $isQa = 0;
    $qaStatus = 'open';
    if (array_key_exists('is_qa', $post)) {
        $isQa = (int)(str_contains($trimmed, '?') || !empty($post['is_qa']));
        $qaStatus = !empty($post['qa_status']) ? (string)$post['qa_status'] : ($isQa ? 'open' : 'open');
        $extraQaSql = ', is_qa = :iq, qa_status = :qs';
    }

    $up = $db->prepare("UPDATE posts SET content = :c, link_url = :lu, link_title = :lt, link_description = :ld, link_image = :li, edited_at = :ea{$extraQaSql} WHERE id = :id AND user_id = :u");
    $up->bindValue(':c', $trimmed, SQLITE3_TEXT);
    $up->bindValue(':lu', $linkUrl, SQLITE3_TEXT);
    $up->bindValue(':lt', $linkTitle, SQLITE3_TEXT);
    $up->bindValue(':ld', $linkDescription, SQLITE3_TEXT);
    $up->bindValue(':li', $linkImage, SQLITE3_TEXT);
    $up->bindValue(':ea', $nowUtc, SQLITE3_TEXT);
    if ($extraQaSql !== '') {
        $up->bindValue(':iq', $isQa, SQLITE3_INTEGER);
        $up->bindValue(':qs', $qaStatus, SQLITE3_TEXT);
    }
    $up->bindValue(':id', $postId, SQLITE3_INTEGER);
    $up->bindValue(':u', $userId, SQLITE3_INTEGER);
    $up->execute();

    return ['success' => true, 'content' => $trimmed, 'edited_at' => $nowUtc];
}

function getUserDraftCount(SQLite3 $db, int $userId): int {
    if ($userId <= 0) {
        return 0;
    }
    $stmt = $db->prepare("SELECT COUNT(*) AS cnt FROM posts WHERE user_id = :u AND status = 'draft'");
    $stmt->bindValue(':u', $userId, SQLITE3_INTEGER);
    $row = $stmt->execute()?->fetchArray(SQLITE3_ASSOC);
    return (int)($row['cnt'] ?? 0);
}

function getUserDraftsAndScheduled(SQLite3 $db, int $userId): array {
    if ($userId <= 0) {
        return [];
    }
    $stmt = $db->prepare("
        SELECT id, content, status, scheduled_at, created_at
        FROM posts
        WHERE user_id = :u AND status IN ('draft', 'scheduled')
        ORDER BY created_at DESC
        LIMIT 50
    ");
    $stmt->bindValue(':u', $userId, SQLITE3_INTEGER);
    $res = @$stmt->execute();
    if (!$res) {
        return [];
    }
    $rows = [];
    while ($r = $res->fetchArray(SQLITE3_ASSOC)) {
        $rows[] = $r;
    }
    return $rows;
}

function recordPostImpressions(SQLite3 $db, array $postRows, int $viewerId): void {
    if (empty($postRows)) {
        return;
    }
    static $seenInReq = [];
    $dateKey = gmdate('Y-m-d');
    if (!isset($_SESSION['_viewed_posts']) || !is_array($_SESSION['_viewed_posts'])) {
        $_SESSION['_viewed_posts'] = [];
    }

    $toIncrement = [];
    foreach ($postRows as $p) {
        $pid = (int)($p['id'] ?? 0);
        $authorId = (int)($p['user_id'] ?? 0);
        if ($pid <= 0 || ($viewerId > 0 && $authorId === $viewerId)) {
            continue;
        }
        $key = $dateKey . ':' . $pid;
        if (isset($seenInReq[$key]) || isset($_SESSION['_viewed_posts'][$key])) {
            continue;
        }
        $seenInReq[$key] = true;
        $_SESSION['_viewed_posts'][$key] = 1;
        $toIncrement[] = ['pid' => $pid, 'uid' => $authorId];
    }

    if (empty($toIncrement)) {
        return;
    }
    // Keep session impression bag bounded
    if (count($_SESSION['_viewed_posts']) > 250) {
        $_SESSION['_viewed_posts'] = array_slice($_SESSION['_viewed_posts'], -150, null, true);
    }

    $upPost = $db->prepare('UPDATE posts SET views_count = COALESCE(views_count, 0) + 1 WHERE id = :id');
    $upDaily = $db->prepare('
        INSERT INTO post_analytics_daily (post_id, user_id, date_key, views, link_clicks)
        VALUES (:pid, :uid, :dt, 1, 0)
        ON CONFLICT(post_id, date_key) DO UPDATE SET views = views + 1
    ');
    if (!$upPost || !$upDaily) {
        return;
    }
    foreach ($toIncrement as $item) {
        $upPost->bindValue(':id', $item['pid'], SQLITE3_INTEGER);
        @$upPost->execute();
        $upDaily->bindValue(':pid', $item['pid'], SQLITE3_INTEGER);
        $upDaily->bindValue(':uid', $item['uid'], SQLITE3_INTEGER);
        $upDaily->bindValue(':dt', $dateKey, SQLITE3_TEXT);
        @$upDaily->execute();
    }
}

function recordProfileVisit(SQLite3 $db, int $profileUserId, int $viewerId): void {
    if ($profileUserId <= 0 || $profileUserId === $viewerId) {
        return;
    }
    $dateKey = gmdate('Y-m-d');
    if (!isset($_SESSION['_visited_profiles']) || !is_array($_SESSION['_visited_profiles'])) {
        $_SESSION['_visited_profiles'] = [];
    }
    $k = $dateKey . ':' . $profileUserId;
    if (isset($_SESSION['_visited_profiles'][$k])) {
        return;
    }
    $_SESSION['_visited_profiles'][$k] = 1;
    $stmt = $db->prepare('
        INSERT INTO profile_visits_daily (profile_user_id, date_key, visits)
        VALUES (:uid, :dt, 1)
        ON CONFLICT(profile_user_id, date_key) DO UPDATE SET visits = visits + 1
    ');
    if ($stmt) {
        $stmt->bindValue(':uid', $profileUserId, SQLITE3_INTEGER);
        $stmt->bindValue(':dt', $dateKey, SQLITE3_TEXT);
        @$stmt->execute();
    }
}

function getCreatorAnalytics(SQLite3 $db, int $userId): array {
    $perks = getUserTierPerks($db, $userId);
    $days = (int)($perks['analytics_days'] ?? 0);
    $allowCtr = !empty($perks['allow_link_ctr']);
    if ($userId <= 0 || $days <= 0) {
        return [
            'enabled' => false,
            'days' => 0,
            'allow_link_ctr' => false,
            'total_views' => 0,
            'total_link_clicks' => 0,
            'profile_visits' => 0,
            'ctr_pct' => 0.0,
            'daily_series' => [],
            'top_posts' => [],
        ];
    }

    $sinceDate = gmdate('Y-m-d', strtotime('-' . max(0, $days - 1) . ' days'));

    $totStmt = $db->prepare("
        SELECT COALESCE(SUM(views_count), 0) AS views, COALESCE(SUM(link_clicks), 0) AS clicks
        FROM posts WHERE user_id = :u AND COALESCE(status, 'published') = 'published'
    ");
    $totStmt->bindValue(':u', $userId, SQLITE3_INTEGER);
    $totRow = $totStmt->execute()?->fetchArray(SQLITE3_ASSOC) ?: ['views' => 0, 'clicks' => 0];

    $winStmt = $db->prepare('
        SELECT COALESCE(SUM(views), 0) AS wviews, COALESCE(SUM(link_clicks), 0) AS wclicks
        FROM post_analytics_daily WHERE user_id = :u AND date_key >= :since
    ');
    $winStmt->bindValue(':u', $userId, SQLITE3_INTEGER);
    $winStmt->bindValue(':since', $sinceDate, SQLITE3_TEXT);
    $winRow = $winStmt->execute()?->fetchArray(SQLITE3_ASSOC) ?: ['wviews' => 0, 'wclicks' => 0];

    $visStmt = $db->prepare('SELECT COALESCE(SUM(visits), 0) AS vis FROM profile_visits_daily WHERE profile_user_id = :u AND date_key >= :since');
    $visStmt->bindValue(':u', $userId, SQLITE3_INTEGER);
    $visStmt->bindValue(':since', $sinceDate, SQLITE3_TEXT);
    $visRow = $visStmt->execute()?->fetchArray(SQLITE3_ASSOC) ?: ['vis' => 0];

    $serStmt = $db->prepare('SELECT date_key, SUM(views) AS views, SUM(link_clicks) AS clicks FROM post_analytics_daily WHERE user_id = :u AND date_key >= :since GROUP BY date_key ORDER BY date_key ASC');
    $serStmt->bindValue(':u', $userId, SQLITE3_INTEGER);
    $serStmt->bindValue(':since', $sinceDate, SQLITE3_TEXT);
    $serRes = $serStmt->execute();
    $series = [];
    while ($sr = $serRes->fetchArray(SQLITE3_ASSOC)) {
        $series[] = [
            'date' => (string)$sr['date_key'],
            'views' => (int)$sr['views'],
            'link_clicks' => (int)$sr['clicks'],
        ];
    }

    $topStmt = $db->prepare("
        SELECT id, public_code, content, link_url, COALESCE(views_count, 0) AS views_count, COALESCE(link_clicks, 0) AS link_clicks, created_at
        FROM posts
        WHERE user_id = :u AND COALESCE(status, 'published') = 'published'
        ORDER BY views_count DESC, id DESC
        LIMIT 5
    ");
    $topStmt->bindValue(':u', $userId, SQLITE3_INTEGER);
    $topRes = $topStmt->execute();
    $topPosts = [];
    while ($tp = $topRes->fetchArray(SQLITE3_ASSOC)) {
        $topPosts[] = $tp;
    }

    $viewsSum = (int)($days === 1 ? $totRow['views'] : $winRow['wviews']);
    $clicksSum = (int)($days === 1 ? $totRow['clicks'] : $winRow['wclicks']);
    $ctr = $viewsSum > 0 ? round(($clicksSum / $viewsSum) * 100, 2) : 0.0;

    return [
        'enabled' => true,
        'days' => $days,
        'allow_link_ctr' => $allowCtr,
        'total_views' => $viewsSum,
        'all_time_views' => (int)$totRow['views'],
        'total_link_clicks' => $clicksSum,
        'profile_visits' => (int)$visRow['vis'],
        'ctr_pct' => $ctr,
        'daily_series' => $series,
        'top_posts' => $topPosts,
    ];
}

function getUserBookmarkFolders(SQLite3 $db, int $userId): array {
    if ($userId <= 0) {
        return [];
    }
    $stmt = $db->prepare('
        SELECT f.id, f.name, COUNT(b.id) AS item_count
        FROM bookmark_folders f
        LEFT JOIN bookmarks b ON b.folder_id = f.id AND b.user_id = f.user_id
        WHERE f.user_id = :u
        GROUP BY f.id
        ORDER BY f.name ASC
    ');
    if (!$stmt) {
        return [];
    }
    $stmt->bindValue(':u', $userId, SQLITE3_INTEGER);
    $res = @$stmt->execute();
    if (!$res) {
        return [];
    }
    $rows = [];
    while ($r = $res->fetchArray(SQLITE3_ASSOC)) {
        $rows[] = $r;
    }
    return $rows;
}

function createBookmarkFolder(SQLite3 $db, int $userId, string $name): array {
    if ($userId <= 0) {
        return ['success' => false, 'http' => 401, 'error' => 'Login diperlukan.'];
    }
    $perks = getUserTierPerks($db, $userId);
    $limit = (int)($perks['bookmark_folder_limit'] ?? 0);
    if ($limit === 0) {
        return ['success' => false, 'http' => 403, 'error' => 'Folder bookmark tersedia mulai paket Basic.'];
    }
    $cleanName = trim($name);
    $cleanName = function_exists('mb_substr') ? mb_substr($cleanName, 0, 32, 'UTF-8') : substr($cleanName, 0, 32);
    if ($cleanName === '') {
        return ['success' => false, 'http' => 400, 'error' => 'Nama folder wajib diisi.'];
    }

    $existing = getUserBookmarkFolders($db, $userId);
    if ($limit > 0 && count($existing) >= $limit) {
        return ['success' => false, 'http' => 403, 'error' => "Maksimal {$limit} folder bookmark untuk paket kamu."];
    }

    $ins = $db->prepare('INSERT OR IGNORE INTO bookmark_folders (user_id, name) VALUES (:u, :n)');
    $ins->bindValue(':u', $userId, SQLITE3_INTEGER);
    $ins->bindValue(':n', $cleanName, SQLITE3_TEXT);
    $ins->execute();

    return ['success' => true, 'folders' => getUserBookmarkFolders($db, $userId)];
}

function deleteBookmarkFolder(SQLite3 $db, int $userId, int $folderId): array {
    if ($userId <= 0 || $folderId <= 0) {
        return ['success' => false, 'http' => 400, 'error' => 'Parameter tidak valid.'];
    }
    $clr = $db->prepare('UPDATE bookmarks SET folder_id = NULL WHERE user_id = :u AND folder_id = :fid');
    $clr->bindValue(':u', $userId, SQLITE3_INTEGER);
    $clr->bindValue(':fid', $folderId, SQLITE3_INTEGER);
    $clr->execute();

    $del = $db->prepare('DELETE FROM bookmark_folders WHERE id = :fid AND user_id = :u');
    $del->bindValue(':fid', $folderId, SQLITE3_INTEGER);
    $del->bindValue(':u', $userId, SQLITE3_INTEGER);
    $del->execute();

    return ['success' => true, 'folders' => getUserBookmarkFolders($db, $userId)];
}

function assignBookmarkToFolder(SQLite3 $db, int $userId, int $postId, ?int $folderId): array {
    if ($userId <= 0 || $postId <= 0) {
        return ['success' => false, 'http' => 400, 'error' => 'Parameter tidak valid.'];
    }
    $targetFolderId = null;
    if ($folderId !== null && $folderId > 0) {
        $chk = $db->prepare('SELECT id FROM bookmark_folders WHERE id = :fid AND user_id = :u LIMIT 1');
        $chk->bindValue(':fid', $folderId, SQLITE3_INTEGER);
        $chk->bindValue(':u', $userId, SQLITE3_INTEGER);
        if (!$chk->execute()?->fetchArray(SQLITE3_ASSOC)) {
            return ['success' => false, 'http' => 404, 'error' => 'Folder tidak ditemukan.'];
        }
        $targetFolderId = $folderId;
    }

    $up = $db->prepare('UPDATE bookmarks SET folder_id = :fid WHERE user_id = :u AND post_id = :pid');
    if ($targetFolderId === null) {
        $up->bindValue(':fid', null, SQLITE3_NULL);
    } else {
        $up->bindValue(':fid', $targetFolderId, SQLITE3_INTEGER);
    }
    $up->bindValue(':u', $userId, SQLITE3_INTEGER);
    $up->bindValue(':pid', $postId, SQLITE3_INTEGER);
    $up->execute();

    return ['success' => true, 'folder_id' => $targetFolderId];
}

function canUserReceiveDmFrom(SQLite3 $db, int $receiverId, int $senderId): array {
    if ($receiverId <= 0 || $senderId <= 0) {
        return ['allowed' => false, 'error' => 'Pengguna tidak valid.'];
    }
    if ($receiverId === $senderId) {
        return ['allowed' => false, 'error' => 'Tidak bisa mengirim DM ke diri sendiri.'];
    }
    $rStmt = $db->prepare('SELECT role, dm_privacy FROM users WHERE id = :id LIMIT 1');
    $rStmt->bindValue(':id', $receiverId, SQLITE3_INTEGER);
    $rec = $rStmt->execute()?->fetchArray(SQLITE3_ASSOC);
    if (!$rec) {
        return ['allowed' => false, 'error' => 'Penerima tidak ditemukan.'];
    }

    $receiverPerks = getUserTierPerks($db, $receiverId);
    $privacy = (!empty($receiverPerks['allow_dm_privacy']) && ($rec['dm_privacy'] ?? 'everyone') === 'mutual')
        ? 'mutual'
        : 'everyone';

    if ($privacy === 'everyone') {
        return ['allowed' => true, 'privacy' => 'everyone'];
    }

    // Check mutual follow: sender follows receiver AND receiver follows sender
    $f1 = $db->prepare('SELECT 1 FROM follows WHERE follower_id = :s AND following_id = :r LIMIT 1');
    $f1->bindValue(':s', $senderId, SQLITE3_INTEGER);
    $f1->bindValue(':r', $receiverId, SQLITE3_INTEGER);
    $has1 = (bool)$f1->execute()?->fetchArray(SQLITE3_NUM);

    $f2 = $db->prepare('SELECT 1 FROM follows WHERE follower_id = :r AND following_id = :s LIMIT 1');
    $f2->bindValue(':r', $receiverId, SQLITE3_INTEGER);
    $f2->bindValue(':s', $senderId, SQLITE3_INTEGER);
    $has2 = (bool)$f2->execute()?->fetchArray(SQLITE3_NUM);

    if (!$has1 || !$has2) {
        return [
            'allowed' => false,
            'privacy' => 'mutual',
            'error' => 'Pengguna ini hanya menerima DM dari akun yang saling follow (Mutual).',
        ];
    }
    return ['allowed' => true, 'privacy' => 'mutual'];
}

function isPollExpired(?string $expiresAt): bool {
    $exp = trim((string)$expiresAt);
    if ($exp === '') {
        return false;
    }
    $ts = strtotime($exp . ' UTC');
    if ($ts === false) {
        $ts = strtotime($exp);
    }
    return $ts !== false && time() > $ts;
}

function generateRandomPostCode(int $length = 8): string {
    $alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
    $out = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= $alphabet[random_int(0, 61)];
    }
    return $out;
}

function ensurePostPublicCode(SQLite3 $db, int $postId): string {
    if ($postId <= 0) {
        return '';
    }
    $sel = @$db->prepare('SELECT public_code FROM posts WHERE id = :id LIMIT 1');
    if ($sel === false) {
        return '';
    }
    $sel->bindValue(':id', $postId, SQLITE3_INTEGER);
    $row = $sel->execute()?->fetchArray(SQLITE3_ASSOC);
    $existing = trim((string)($row['public_code'] ?? ''));
    if ($existing !== '') {
        return $existing;
    }

    $chk = @$db->prepare('SELECT 1 FROM posts WHERE public_code = :c LIMIT 1');
    $up = @$db->prepare("UPDATE posts SET public_code = :c WHERE id = :id AND COALESCE(public_code, '') = ''");
    if ($chk === false || $up === false) {
        return '';
    }
    for ($attempt = 0; $attempt < 12; $attempt++) {
        $cand = generateRandomPostCode(8);
        $chk->bindValue(':c', $cand, SQLITE3_TEXT);
        if (!$chk->execute()?->fetchArray(SQLITE3_NUM)) {
            $up->bindValue(':c', $cand, SQLITE3_TEXT);
            $up->bindValue(':id', $postId, SQLITE3_INTEGER);
            @$up->execute();
            return $cand;
        }
    }
    return '';
}

function buildPostPath(array|string $postOrUsername, mixed $second = null, mixed $third = '', string $fourth = ''): string {
    if (is_array($postOrUsername)) {
        $post = $postOrUsername;
        $db = ($second instanceof SQLite3) ? $second : null;
        $prefix = is_string($third) ? $third : '';
        $base = ($prefix !== '' && $prefix !== '/') ? rtrim($prefix, '/') . '/' : '/';
        $postId = (int)($post['id'] ?? 0);
        $code = trim((string)($post['public_code'] ?? ''));
        if ($code === '' && $db !== null && $postId > 0) {
            $code = ensurePostPublicCode($db, $postId);
        }
        $username = trim((string)($post['username'] ?? ''));
        if ($code !== '') {
            if ($username !== '') {
                return $base . rawurlencode($username) . '/status/' . rawurlencode($code);
            }
            return $base . 'post/' . rawurlencode($code);
        }
        return $base . 'post/?id=' . $postId;
    }

    $username = trim((string)$postOrUsername);
    $code = is_string($second) ? trim($second) : '';
    $id = is_numeric($third) ? (int)$third : 0;
    $prefix = $fourth !== '' ? $fourth : (is_string($third) && !is_numeric($third) ? $third : '');
    $base = ($prefix !== '' && $prefix !== '/') ? rtrim($prefix, '/') . '/' : '/';
    if ($code !== '') {
        if ($username !== '') {
            return $base . rawurlencode($username) . '/status/' . rawurlencode($code);
        }
        return $base . 'post/' . rawurlencode($code);
    }
    if ($id > 0) {
        return $base . 'post/?id=' . $id;
    }
    return $base;
}

function buildPostUrlById(SQLite3 $db, int $postId, string $prefix = ''): string {
    if ($postId <= 0) {
        return $prefix . 'index.php';
    }
    $stmt = @$db->prepare('SELECT posts.id, posts.public_code, users.username FROM posts JOIN users ON posts.user_id = users.id WHERE posts.id = :id LIMIT 1');
    if ($stmt === false) {
        return $prefix . 'post/?id=' . $postId;
    }
    $stmt->bindValue(':id', $postId, SQLITE3_INTEGER);
    $row = $stmt->execute()?->fetchArray(SQLITE3_ASSOC);
    if (!$row) {
        return $prefix . 'post/?id=' . $postId;
    }
    return buildPostPath($row, $db, $prefix);
}
