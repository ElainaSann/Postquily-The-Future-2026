<?php
/**
 * FeedService: Avatar rendering, threaded comments, polls, place/link cards,
 * batch post metadata preloading, and full post HTML rendering.
 */

function getAvatarHtml(string $username, string $avatar_url, int $size = 36): string {
    $style = "width:{$size}px;height:{$size}px;border-radius:50%;";
    if (!empty($avatar_url)) {
        $rp = $GLOBALS['root_path'] ?? '';
        if (!preg_match('~^https?://|^//|^/~', $avatar_url)) {
            $avatar_url = $rp . ltrim($avatar_url, '/');
        }
        return '<img src="' . htmlspecialchars($avatar_url) . '" style="' . $style . 'object-fit:cover;" alt="' . htmlspecialchars($username) . '" loading="lazy" decoding="async">';
    }
    $fallbackSeed = trim($username) !== '' ? trim($username) : 'user';
    $fallbackUrl = 'https://api.dicebear.com/11.x/shadows/svg?seed=' . rawurlencode($fallbackSeed);
    return '<img src="' . htmlspecialchars($fallbackUrl) . '" style="' . $style . 'object-fit:cover;background:#f1f5f9;" alt="' . htmlspecialchars($username) . '" loading="lazy" decoding="async">';
}

function renderThreadedComments(array $cbp, int $parent_id, int $post_id, int $depth = 0, bool $isQa = false, bool $isPostOwner = false, string $qaStatus = 'open'): string {
    if (!isset($cbp[$parent_id]) || $depth > 4) return '';
    $html = '';

    // If Q&A and top-level, sort so accepted solution appears first
    $commentsList = $cbp[$parent_id];
    if ($isQa && $parent_id === 0 && is_array($commentsList)) {
        usort($commentsList, function($a, $b) {
            $solA = !empty($a['is_solution']) ? 1 : 0;
            $solB = !empty($b['is_solution']) ? 1 : 0;
            return $solB <=> $solA;
        });
    }

    foreach ($commentsList as $cm) {
        $has_children = isset($cbp[$cm['id']]);
        $child_count  = $has_children ? count($cbp[$cm['id']]) : 0;
        $indent_class = $depth > 0 ? 'comment-reply-node' : '';
        $av  = getAvatarHtml($cm['username'], $cm['avatar_url'] ?? '', $depth === 0 ? 32 : 26);
        $cid = (int)$cm['id'];
        $pid = (int)$post_id;
        $isSolution = !empty($cm['is_solution']);
        $solutionClass = ($isQa && $depth === 0 && $isSolution) ? ' qa-solution-card' : '';

        $comment_user_id = (int)($cm['user_id'] ?? 0);
        $can_del_cmt = canDisplayModDeleteButton((int)($_SESSION['user_id'] ?? 0), (string)($_SESSION['role'] ?? 'user'), $comment_user_id, (string)($cm['role'] ?? 'user'));
        $html .= '<div class="comment-node ' . $indent_class . $solutionClass . '" data-comment-id="' . $cid . '" data-user-id="' . $comment_user_id . '" data-can-delete="' . ($can_del_cmt ? '1' : '0') . '">';
        if ($depth > 0) $html .= '<div class="thread-connector"><span class="thread-line"></span></div>';
        $html .= '<div class="comment-body-wrap">';
        $html .= '<div class="comment-avatar">' . $av . '</div>';
        $html .= '<div class="comment-content-area">';

        if ($isQa && $depth === 0 && $isSolution) {
            $html .= '<div class="d-flex align-items-center justify-content-between mb-1.5 flex-wrap gap-1">';
            $html .= '<span class="badge bg-success text-white rounded-pill px-2.5 py-1 fw-bold small"><i class="bi bi-check-circle-fill me-1"></i>Jawaban Membantu (Solusi)</span>';
            if ($isPostOwner && $qaStatus !== 'closed') {
                $html .= '<button type="button" class="btn btn-link btn-sm text-danger text-decoration-none p-0" onclick="toggleQaSolution(' . $pid . ', ' . $cid . ', 0)" style="font-size:0.73rem;"><i class="bi bi-x-circle me-1"></i>Batalkan Solusi</button>';
            }
            $html .= '</div>';
        }

        $html .= '<div class="comment-bubble copyable-text">';
        $html .= '<span class="comment-author" style="display:inline-flex;align-items:center;gap:4px;">@' . htmlspecialchars($cm['username']) . getAdminCheckmarkHtml($cm['role'] ?? 'user', 14, (int)($cm['ql_level'] ?? 1)) . '</span>';
        $html .= '<span class="comment-text">' . nl2br(htmlspecialchars($cm['content'])) . '</span>';
        $html .= '</div>';
        $html .= '<div class="comment-meta">';
        $html .= '<span class="comment-time">' . formatSmartPostDate((string)$cm['created_at'], true) . '</span>';
        $html .= ' · <button class="btn-reply-toggle" onclick="toggleReplyForm(' . $cid . ',' . $pid . ')"><i class="bi bi-reply"></i> Reply</button>';
        if ($isQa && $depth === 0 && !$isSolution && $isPostOwner && $qaStatus !== 'closed') {
            $html .= ' · <button type="button" class="btn-reply-toggle text-success fw-bold" onclick="toggleQaSolution(' . $pid . ', ' . $cid . ', 1)"><i class="bi bi-check-circle me-1"></i>Tandai Solusi</button>';
        }
        if ($can_del_cmt) {
            $html .= ' · <button class="btn-reply-toggle text-danger" onclick="deleteCommentNode(' . $cid . ', this)"><i class="bi bi-trash3"></i> Delete</button>';
        }
        if ($child_count > 0) {
            $html .= ' · <button class="btn-toggle-children" onclick="toggleChildren(' . $cid . ')"><span id="toggle-label-' . $cid . '">' . formatCompactCount($child_count) . ' replies</span></button>';
        }
        $html .= '</div>';
        $html .= '<div id="reply-form-' . $cid . '" class="inline-reply-form" style="display:none;">';
        $html .= '<form method="POST" action="' . ($GLOBALS['root_path'] ?? '') . 'api/comment.php" class="d-flex gap-2 align-items-center mt-1">';
        $html .= csrfField();
        $html .= '<input type="hidden" name="post_id" value="' . $pid . '">';
        $html .= '<input type="hidden" name="parent_id" value="' . $cid . '">';
        $html .= '<input type="text" name="comment_content" class="reply-input" placeholder="Reply to @' . htmlspecialchars($cm['username']) . '..." required autocomplete="off">';
        $html .= '<button name="create_comment" class="btn-send-reply"><i class="bi bi-send-fill"></i></button>';
        $html .= '</form></div>';
        if ($has_children) {
            $html .= '<div id="children-' . $cid . '" class="comment-children">' . renderThreadedComments($cbp, $cid, $post_id, $depth + 1, $isQa, $isPostOwner, $qaStatus) . '</div>';
        }
        $html .= '</div></div></div>';
    }
    return $html;
}

function renderPollHtml(array $post, SQLite3 $db, ?array $preloadedPoll = null, bool $hasPreloadedPoll = false): string {
    if ($hasPreloadedPoll) {
        if ($preloadedPoll === null) {
            return '';
        }
        $poll = $preloadedPoll['row'] ?? null;
        if (!is_array($poll)) {
            return '';
        }
        $options = json_decode((string)$poll['options'], true);
        if (!is_array($options) || count($options) < 2) {
            return '';
        }
        $bar_color = (string)($poll['bar_color'] ?? '#0d6efd');
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $bar_color) !== 1) {
            $bar_color = '#0d6efd';
        }
        $poll_id = (int)$poll['id'];
        $total = (int)($preloadedPoll['total'] ?? 0);
        $has_voted = (bool)($preloadedPoll['has_voted'] ?? false);
        $my_vote = (int)($preloadedPoll['my_vote'] ?? -1);
        $countsMap = $preloadedPoll['counts'] ?? [];
        $counts = [];
        for ($i = 0; $i < count($options); $i++) {
            $counts[] = (int)($countsMap[$i] ?? 0);
        }
    } else {
        $pollStmt = $db->prepare('SELECT * FROM polls WHERE post_id = :pid LIMIT 1');
        $pollStmt->bindValue(':pid', (int)$post['id'], SQLITE3_INTEGER);
        $pollRes = $pollStmt->execute();
        $poll = $pollRes ? $pollRes->fetchArray(SQLITE3_ASSOC) : false;
        if (!$poll) return '';
        $options = json_decode((string)$poll['options'], true);
        if (!is_array($options) || count($options) < 2) return '';
        $bar_color = (string)($poll['bar_color'] ?? '#0d6efd');
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $bar_color) !== 1) {
            $bar_color = '#0d6efd';
        }
        $poll_id = (int)$poll['id'];
        $totStmt = $db->prepare('SELECT COUNT(*) FROM poll_votes WHERE poll_id = :pid');
        $totStmt->bindValue(':pid', $poll_id, SQLITE3_INTEGER);
        $total = (int)$totStmt->execute()->fetchArray(SQLITE3_NUM)[0];

        $has_voted = false;
        $my_vote = -1;
        if (isset($_SESSION['user_id'])) {
            $uvStmt = $db->prepare('SELECT option_index FROM poll_votes WHERE poll_id = :pid AND user_id = :uid LIMIT 1');
            $uvStmt->bindValue(':pid', $poll_id, SQLITE3_INTEGER);
            $uvStmt->bindValue(':uid', (int)$_SESSION['user_id'], SQLITE3_INTEGER);
            $uvRow = $uvStmt->execute()->fetchArray(SQLITE3_NUM);
            if ($uvRow !== false) {
                $has_voted = true;
                $my_vote = (int)$uvRow[0];
            }
        }

        $counts = [];
        $cntStmt = $db->prepare('SELECT COUNT(*) FROM poll_votes WHERE poll_id = :pid AND option_index = :idx');
        for ($i = 0; $i < count($options); $i++) {
            $cntStmt->reset();
            $cntStmt->bindValue(':pid', $poll_id, SQLITE3_INTEGER);
            $cntStmt->bindValue(':idx', $i, SQLITE3_INTEGER);
            $counts[] = (int)$cntStmt->execute()->fetchArray(SQLITE3_NUM)[0];
        }
    }

    $expiresAt = (string)($poll['expires_at'] ?? '');
    $isExpired = function_exists('isPollExpired') && isPollExpired($expiresAt);
    $showResults = $has_voted || $isExpired;

    ob_start(); ?>
    <div class="poll-container mb-3" id="poll-<?= $poll_id ?>">
        <?php foreach ($options as $i => $opt):
            $pct = $total > 0 ? round(($counts[$i] / $total) * 100) : 0;
            $is_my_vote = $has_voted && $my_vote === $i;
        ?>
        <div class="poll-option mb-2 <?= $showResults ? 'poll-result' : 'poll-votable' ?>" 
             data-poll-id="<?= $poll_id ?>" data-option-index="<?= $i ?>"
             style="<?= $showResults ? '' : 'cursor:pointer;' ?>">
            <?php if ($showResults): ?>
                <div class="poll-bar-bg">
                    <div class="poll-bar-fill" style="width:<?= $pct ?>%;background:<?= htmlspecialchars($bar_color) ?>;"></div>
                    <div class="poll-bar-label">
                        <span><?= htmlspecialchars((string)$opt) ?> <?= $is_my_vote ? '<i class="bi bi-check-circle-fill ms-1" style="font-size:12px;color:#0f172a;"></i>' : '' ?></span>
                        <span class="poll-pct"><?= $pct ?>%</span>
                    </div>
                </div>
                <small class="text-muted"><?= formatCompactCount($counts[$i]) ?> votes</small>
            <?php else: ?>
                <div class="poll-bar-bg">
                    <div class="poll-bar-label">
                        <span><?= htmlspecialchars((string)$opt) ?></span>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
        <div class="d-flex align-items-center justify-content-between">
            <small class="text-muted"><?= formatCompactCount($total) ?> vote<?= $total !== 1 ? 's' : '' ?></small>
            <?php if ($expiresAt !== ''): ?>
            <small class="text-muted"><?= $isExpired ? 'Polling berakhir' : ('Berakhir ' . formatSmartPostDate($expiresAt, true)) ?></small>
            <?php endif; ?>
        </div>
    </div>
    <?php return ob_get_clean();
}

function renderPlaceCard(array $post, SQLite3 $db): string {
    $slug = strtolower(trim((string) ($post['place_slug'] ?? '')));
    $name = trim((string) ($post['place_name'] ?? ''));
    if ($slug === '' || $name === '' || preg_match('/^[a-z0-9-]+$/', $slug) !== 1) {
        return '';
    }

    $liveBase = resolveLamanOrderBaseUrl(null, $db);
    $targetUrl = $liveBase . '/go/place/' . rawurlencode($slug) . '?ref=postquily&post_id=' . (int) ($post['id'] ?? 0);
    $address = trim((string) ($post['place_address'] ?? ''));
    $tagline = trim((string) ($post['place_tagline'] ?? ''));
    $priceRange = trim((string) ($post['place_price_range'] ?? ''));
    $image = lamanSanitizeHttpUrl((string) ($post['place_image'] ?? ''));

    $metaParts = array_filter([$address !== '' ? $address : $tagline, $priceRange], static fn (string $v): bool => $v !== '');
    $metaText = implode(' • ', $metaParts);

    ob_start(); ?>
    <a href="<?= htmlspecialchars($targetUrl, ENT_QUOTES, 'UTF-8') ?>" class="place-order-card mb-3">
        <?php if ($image !== ''): ?>
            <img src="<?= htmlspecialchars($image, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>" class="place-order-thumb" loading="lazy" onerror="this.style.display='none'">
        <?php else: ?>
            <div class="place-order-thumb"><i class="bi bi-geo-alt-fill"></i></div>
        <?php endif; ?>
        <div class="place-order-body">
            <div class="place-order-kicker"><i class="bi bi-geo-alt-fill"></i><span>Lokasi Makan</span></div>
            <div class="place-order-title"><?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?></div>
            <?php if ($metaText !== ''): ?>
                <div class="place-order-meta"><?= htmlspecialchars($metaText, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
        </div>
        <span class="place-order-cta">Order <i class="bi bi-arrow-right-short"></i></span>
    </a>
    <?php return ob_get_clean();
}

function renderLinkCard(array $post): string {
    $url = trim($post['link_url'] ?? '');
    if ($url === '') return '';
    $title = trim($post['link_title'] ?? '');
    $description = trim($post['link_description'] ?? '');
    $image = trim($post['link_image'] ?? '');
    $domain = parse_url($url, PHP_URL_HOST) ?: '';

    $displayTitle = $title !== '' ? $title : ($domain !== '' ? $domain : $url);
    $displayUrl   = $domain !== '' ? $domain : $url;
    $rp = $GLOBALS['root_path'] ?? '';
    $postId = (int)($post['id'] ?? 0);
    $hrefUrl = $postId > 0 ? ($rp . 'api/link_out.php?post_id=' . $postId) : $url;

    ob_start(); ?>
    <a href="<?= htmlspecialchars($hrefUrl) ?>" target="_blank" rel="noopener nofollow" class="link-card mb-3">
        <?php if ($image !== ''): ?>
        <div class="link-card-image-wrap">
            <img src="<?= htmlspecialchars($image) ?>" alt="" loading="lazy" onerror="this.parentElement.remove()">
        </div>
        <?php endif; ?>
        <div class="link-card-body">
            <div class="link-card-title"><?= htmlspecialchars($displayTitle) ?></div>
            <?php if ($description !== ''): ?>
            <div class="link-card-desc"><?= htmlspecialchars($description) ?></div>
            <?php endif; ?>
            <div class="link-card-url"><?= htmlspecialchars($displayUrl) ?></div>
        </div>
    </a>
    <?php return ob_get_clean();
}

function &getPreloadedPostMetaCache(): array {
    static $cache = [];
    return $cache;
}

function preloadPostsMeta(array $postIds, int $currentUserId = 0, ?SQLite3 $db = null): array {
    if ($db === null) {
        $db = $GLOBALS['db'] ?? null;
    }
    if (!$db instanceof SQLite3) {
        return [];
    }

    $ids = array_values(array_unique(array_filter(array_map('intval', $postIds), static fn (int $id): bool => $id > 0)));
    if (empty($ids)) {
        return [];
    }

    $meta = [];
    foreach ($ids as $id) {
        $meta[$id] = [
            'like_count' => 0,
            'is_liked' => false,
            'repost_count' => 0,
            'is_reposted' => false,
            'is_bookmarked' => false,
            'comment_count' => 0,
            'comments_by_parent' => [],
            'poll' => null,
        ];
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $execInQuery = static function (string $sql, array $inIds, ?int $leadingUid = null) use ($db) {
        $stmt = $db->prepare($sql);
        if ($stmt === false) {
            return false;
        }
        $paramIdx = 1;
        if ($leadingUid !== null) {
            $stmt->bindValue($paramIdx++, $leadingUid, SQLITE3_INTEGER);
        }
        foreach ($inIds as $inId) {
            $stmt->bindValue($paramIdx++, (int)$inId, SQLITE3_INTEGER);
        }
        return $stmt->execute();
    };

    $sql = "SELECT post_id, COUNT(*) AS cnt FROM likes WHERE post_id IN ({$placeholders}) GROUP BY post_id";
    $res = $execInQuery($sql, $ids);
    while ($res && ($row = $res->fetchArray(SQLITE3_ASSOC))) {
        $pid = (int)$row['post_id'];
        if (isset($meta[$pid])) {
            $meta[$pid]['like_count'] = (int)$row['cnt'];
        }
    }

    $sql = "SELECT post_id, COUNT(*) AS cnt FROM reposts WHERE post_id IN ({$placeholders}) GROUP BY post_id";
    $res = $execInQuery($sql, $ids);
    while ($res && ($row = $res->fetchArray(SQLITE3_ASSOC))) {
        $pid = (int)$row['post_id'];
        if (isset($meta[$pid])) {
            $meta[$pid]['repost_count'] = (int)$row['cnt'];
        }
    }

    if ($currentUserId > 0) {
        $uid = (int)$currentUserId;
        $sql = "SELECT post_id FROM likes WHERE user_id = ? AND post_id IN ({$placeholders})";
        $res = $execInQuery($sql, $ids, $uid);
        while ($res && ($row = $res->fetchArray(SQLITE3_ASSOC))) {
            $pid = (int)$row['post_id'];
            if (isset($meta[$pid])) {
                $meta[$pid]['is_liked'] = true;
            }
        }

        $sql = "SELECT post_id FROM reposts WHERE user_id = ? AND post_id IN ({$placeholders})";
        $res = $execInQuery($sql, $ids, $uid);
        while ($res && ($row = $res->fetchArray(SQLITE3_ASSOC))) {
            $pid = (int)$row['post_id'];
            if (isset($meta[$pid])) {
                $meta[$pid]['is_reposted'] = true;
            }
        }

        $sql = "SELECT post_id FROM bookmarks WHERE user_id = ? AND post_id IN ({$placeholders})";
        $res = $execInQuery($sql, $ids, $uid);
        while ($res && ($row = $res->fetchArray(SQLITE3_ASSOC))) {
            $pid = (int)$row['post_id'];
            if (isset($meta[$pid])) {
                $meta[$pid]['is_bookmarked'] = true;
            }
        }
    }

    $sql = "SELECT comments.*, users.username, users.avatar_url, users.role, COALESCE(users.ql_level, 1) as ql_level FROM comments JOIN users ON comments.user_id = users.id WHERE post_id IN ({$placeholders}) ORDER BY comments.created_at ASC";
    $res = $execInQuery($sql, $ids);
    while ($res && ($cm = $res->fetchArray(SQLITE3_ASSOC))) {
        $postId = (int)$cm['post_id'];
        if (!isset($meta[$postId])) {
            continue;
        }
        $parentId = is_null($cm['parent_id']) ? 0 : (int)$cm['parent_id'];
        $meta[$postId]['comments_by_parent'][$parentId][] = $cm;
        $meta[$postId]['comment_count']++;
    }

    $pollIdToPostId = [];
    $sql = "SELECT * FROM polls WHERE post_id IN ({$placeholders})";
    $res = $execInQuery($sql, $ids);
    while ($res && ($poll = $res->fetchArray(SQLITE3_ASSOC))) {
        $postId = (int)$poll['post_id'];
        $pollId = (int)$poll['id'];
        if (!isset($meta[$postId])) {
            continue;
        }
        $pollIdToPostId[$pollId] = $postId;
        $meta[$postId]['poll'] = [
            'row' => $poll,
            'total' => 0,
            'counts' => [],
            'has_voted' => false,
            'my_vote' => -1,
        ];
    }

    if (!empty($pollIdToPostId)) {
        $pollIds = array_keys($pollIdToPostId);
        $pollPlaceholders = implode(',', array_fill(0, count($pollIds), '?'));
        $sql = "SELECT poll_id, option_index, COUNT(*) AS cnt FROM poll_votes WHERE poll_id IN ({$pollPlaceholders}) GROUP BY poll_id, option_index";
        $res = $execInQuery($sql, $pollIds);
        while ($res && ($row = $res->fetchArray(SQLITE3_ASSOC))) {
            $pollId = (int)$row['poll_id'];
            $optIdx = (int)$row['option_index'];
            $cnt = (int)$row['cnt'];
            if (isset($pollIdToPostId[$pollId])) {
                $postId = $pollIdToPostId[$pollId];
                $meta[$postId]['poll']['counts'][$optIdx] = $cnt;
                $meta[$postId]['poll']['total'] += $cnt;
            }
        }

        if ($currentUserId > 0) {
            $uid = (int)$currentUserId;
            $sql = "SELECT poll_id, option_index FROM poll_votes WHERE user_id = ? AND poll_id IN ({$pollPlaceholders})";
            $res = $execInQuery($sql, $pollIds, $uid);
            while ($res && ($row = $res->fetchArray(SQLITE3_ASSOC))) {
                $pollId = (int)$row['poll_id'];
                if (isset($pollIdToPostId[$pollId])) {
                    $postId = $pollIdToPostId[$pollId];
                    $meta[$postId]['poll']['has_voted'] = true;
                    $meta[$postId]['poll']['my_vote'] = (int)$row['option_index'];
                }
            }
        }
    }

    $cache = &getPreloadedPostMetaCache();
    $dbKey = spl_object_id($db) . ':' . $currentUserId;
    if (!isset($cache[$dbKey])) {
        $cache[$dbKey] = [];
    }
    foreach ($meta as $pid => $entry) {
        $cache[$dbKey][$pid] = $entry;
    }

    return $meta;
}

function renderPostHtml(array $post, SQLite3 $db, ?array $preloadedMeta = null): string {
    global $root_path;
    $rp = $root_path ?? '';

    ob_start();
    $role = $post['role'] ?? 'user';
    $is_superadmin = $role === 'superadmin';
    $is_admin = $role === 'admin';
    $is_silo = in_array($post['username'], ['silo', 'rizal']);
    $show_username = true; // Always show username
    if ($is_silo)                      { $role_class = "silo-anim"; }
    elseif ($is_admin) { $role_class = "role-admin"; }
    else                               { $role_class = "role-user"; }

    $is_premium = isset($post['is_premium']) && $post['is_premium'] == 1;

    $postId = (int)$post['id'];
    $currentUserId = (int)($_SESSION['user_id'] ?? 0);
    $postMeta = null;
    if ($preloadedMeta !== null) {
        if (array_key_exists('like_count', $preloadedMeta)) {
            $postMeta = $preloadedMeta;
        } elseif (isset($preloadedMeta[$postId]) && is_array($preloadedMeta[$postId])) {
            $postMeta = $preloadedMeta[$postId];
        }
    }
    if ($postMeta === null) {
        $cache = &getPreloadedPostMetaCache();
        $dbKey = spl_object_id($db) . ':' . $currentUserId;
        if (isset($cache[$dbKey][$postId])) {
            $postMeta = $cache[$dbKey][$postId];
        }
    }

    if ($postMeta !== null) {
        $like_count = (int)$postMeta['like_count'];
        $is_liked = (bool)$postMeta['is_liked'];
        $repost_count = (int)$postMeta['repost_count'];
        $is_reposted = (bool)$postMeta['is_reposted'];
        $is_bookmarked = (bool)$postMeta['is_bookmarked'];
        $cbp = $postMeta['comments_by_parent'];
        $total_cmt = (int)$postMeta['comment_count'];
        $hasPreloadedPoll = array_key_exists('poll', $postMeta);
        $preloadedPoll = $postMeta['poll'] ?? null;
    } else {
        $countByPost = static function (string $sql) use ($db, $postId): int {
            $s = $db->prepare($sql);
            $s->bindValue(':pid', $postId, SQLITE3_INTEGER);
            return (int)$s->execute()->fetchArray(SQLITE3_NUM)[0];
        };
        $existsByPostUser = static function (string $sql) use ($db, $postId, $currentUserId): bool {
            $s = $db->prepare($sql);
            $s->bindValue(':pid', $postId, SQLITE3_INTEGER);
            $s->bindValue(':uid', $currentUserId, SQLITE3_INTEGER);
            return (bool)$s->execute()->fetchArray(SQLITE3_NUM)[0];
        };

        // Likes
        $like_count = $countByPost('SELECT COUNT(*) FROM likes WHERE post_id = :pid');
        $is_liked   = $currentUserId > 0 ? $existsByPostUser('SELECT COUNT(*) FROM likes WHERE post_id = :pid AND user_id = :uid') : false;

        // Reposts
        $repost_count = $countByPost('SELECT COUNT(*) FROM reposts WHERE post_id = :pid');
        $is_reposted  = $currentUserId > 0 ? $existsByPostUser('SELECT COUNT(*) FROM reposts WHERE post_id = :pid AND user_id = :uid') : false;

        // Bookmarks
        $is_bookmarked = $currentUserId > 0 ? $existsByPostUser('SELECT COUNT(*) FROM bookmarks WHERE post_id = :pid AND user_id = :uid') : false;

        // Comments
        $all_cmt_stmt = $db->prepare('SELECT comments.*, users.username, users.avatar_url, users.role, COALESCE(users.ql_level, 1) as ql_level FROM comments JOIN users ON comments.user_id = users.id WHERE post_id=:p ORDER BY comments.created_at ASC');
        $all_cmt_stmt->bindValue(':p', $postId, SQLITE3_INTEGER);
        $all_cmt_res   = $all_cmt_stmt->execute();
        $cbp = []; $total_cmt = 0;
        while ($cm = $all_cmt_res->fetchArray(SQLITE3_ASSOC)) {
            $pid = is_null($cm['parent_id']) ? 0 : (int)$cm['parent_id'];
            $cbp[$pid][] = $cm;
            $total_cmt++;
        }
        $hasPreloadedPoll = false;
        $preloadedPoll = null;
    }

    $can_delete = canDisplayModDeleteButton(
        (int)($_SESSION['user_id'] ?? 0),
        (string)($_SESSION['role'] ?? 'user'),
        (int)$post['user_id'],
        (string)($post['role'] ?? 'user')
    );

    $isOwner = $currentUserId > 0 && $currentUserId === (int)$post['user_id'];
    $editState = $isOwner && function_exists('getPostEditStatus')
        ? getPostEditStatus($db, $currentUserId, $post)
        : ['can_edit' => false, 'reason' => 'not_owner'];
    $canEditPost = !empty($editState['can_edit']);
    $isPinnedView = !empty($post['_is_pinned']);
    $pinStyle = (string)($post['_pin_style'] ?? 'basic');
    $isPinnedByOwner = $isPinnedView || !empty($post['_is_pinned_by_owner']);

    $pinnedCardClass = '';
    if ($isPinnedView) {
        if ($pinStyle === 'featured') {
            $pinnedCardClass = ' post-pinned-featured';
        } elseif ($pinStyle === 'highlight') {
            $pinnedCardClass = ' post-pinned-highlight';
        } else {
            $pinnedCardClass = ' post-pinned-basic';
        }
    }

    $moodText = trim((string)($post['mood_text'] ?? ''));
    $threadCount = (int)($post['_thread_count'] ?? 0);
    $threadRootId = (int)($post['thread_root_id'] ?? 0);
    if ($threadCount <= 1 && $threadRootId > 0) {
        $threadCount = 2;
    }

    $viewerPerks = ($currentUserId > 0 && function_exists('getUserTierPerks'))
        ? getUserTierPerks($db, $currentUserId)
        : [];
    $showOwnerViews = $isOwner && ((int)($viewerPerks['analytics_days'] ?? 0) > 0);
    $viewsCount = (int)($post['views_count'] ?? 0);

    $isQaPost = !empty($post['is_qa']) || (isset($post['content']) && strpos((string)$post['content'], '?') !== false);
    $qaStatus = (string)($post['qa_status'] ?? '');
    if ($isQaPost && ($qaStatus === '' || $qaStatus === '0')) {
        $qaStatus = 'open';
    }

    $userHasAnswered = false;
    if ($currentUserId > 0 && isset($cbp[0]) && is_array($cbp[0])) {
        foreach ($cbp[0] as $ans) {
            if ((int)($ans['user_id'] ?? 0) === $currentUserId) {
                $userHasAnswered = true;
                break;
            }
        }
    }

    $imagesList = function_exists('getPostImagesList') ? getPostImagesList($post) : (!empty($post['image_url']) ? [(string)$post['image_url']] : []);

    $avatar_html = getAvatarHtml($post['username'], $post['avatar_url'] ?? '', 48);
    ?>
    <div class="post-card mb-0 border-bottom p-3<?= $pinnedCardClass ?>" id="post-<?= $post['id'] ?>">
        <?php if ($isPinnedView): ?>
        <div class="d-flex align-items-center gap-1 mb-1" style="font-size:.73rem;font-weight:700;color:<?= $pinStyle === 'featured' ? '#b45309' : ($pinStyle === 'highlight' ? '#0d6efd' : '#64748b') ?>;">
            <i class="bi bi-pin-angle-fill"></i>
            <span><?= $pinStyle === 'featured' ? 'Featured Post' : 'Pinned Post' ?></span>
        </div>
        <?php endif; ?>
        <?php $profileBaseUrl = ($rp !== '' && $rp !== '/') ? ($rp . 'profile/') : '/profile/'; ?>
        <div class="d-flex gap-3">
            <a href="<?= $profileBaseUrl ?><?= urlencode($post['username']) ?>" class="flex-shrink-0 user-avatar-popover-trigger" data-popover-username="<?= htmlspecialchars($post['username'], ENT_QUOTES, 'UTF-8') ?>">
                <div class="modern-avatar"><?= $avatar_html ?></div>
            </a>
            <div class="flex-grow-1" style="min-width:0;">
                <div class="d-flex align-items-center gap-1 flex-wrap justify-content-between">
                    <div class="d-flex align-items-center gap-1 flex-wrap">
                        <?php if ($show_username): ?>
                        <a href="<?= $profileBaseUrl ?><?= urlencode($post['username']) ?>" class="fw-bold text-decoration-none text-dark d-inline-flex align-items-center gap-1 flex-wrap"><span class="<?= $role_class ?>">@<?= htmlspecialchars($post['username']) ?></span><?= getAdminCheckmarkHtml($role, 16, max(1, (int)($post['ql_level'] ?? 1))) ?></a>
                        <?= function_exists('getFactionMiniBadgeHtml') ? getFactionMiniBadgeHtml($db, (int)$post['user_id']) : '' ?>
                        <?php endif; ?>
                        <?php if ($moodText !== ''): ?>
                        <span class="badge rounded-pill bg-light text-dark border" style="font-size:.66rem;font-weight:600;"><?= htmlspecialchars($moodText) ?></span>
                        <?php endif; ?>
                        <?php $postViewUrl = function_exists('buildPostPath') ? buildPostPath($post, $db, $rp) : ($rp . 'post/?id=' . (int)$post['id']); ?>
                        <a href="<?= htmlspecialchars($postViewUrl, ENT_QUOTES, 'UTF-8') ?>" class="text-muted small text-decoration-none" title="<?= htmlspecialchars((string)$post['created_at']) ?>">· <?= formatSmartPostDate((string)$post['created_at']) ?></a>
                        <?php if (!empty($post['edited_at'])): ?>
                        <span class="text-muted small fst-italic" title="Edited <?= htmlspecialchars((string)$post['edited_at']) ?>">· Edited</span>
                        <?php endif; ?>
                    </div>
                    <div class="d-flex gap-1 align-items-center">
                        <?php if ($isOwner): ?>
                            <button onclick="pinPost(<?= (int)$post['id'] ?>, this)" class="btn-action <?= $isPinnedByOwner ? 'text-primary' : 'text-muted' ?>" style="font-size:0.78rem;" title="<?= $isPinnedByOwner ? 'Unpin dari Profil' : 'Pin ke Profil' ?>"><i class="bi <?= $isPinnedByOwner ? 'bi-pin-angle-fill' : 'bi-pin-angle' ?>"></i></button>
                        <?php endif; ?>
                        <?php if ($canEditPost): ?>
                            <button onclick="openEditPostModal(<?= (int)$post['id'] ?>)" class="btn-action text-muted" style="font-size:0.78rem;" title="Edit Post"><i class="bi bi-pencil-square"></i></button>
                        <?php endif; ?>
                        <a href="<?= htmlspecialchars($postViewUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn-action text-muted" style="font-size:0.75rem;" title="View post"><i class="bi bi-arrows-angle-expand"></i></a>
                        <?php if ($can_delete): ?>
                            <button onclick="deletePost(<?= $post['id'] ?>)" class="btn-action text-danger" style="font-size:0.8rem;" title="Delete"><i class="bi bi-trash3"></i></button>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if ($isQaPost): ?>
                <div class="qa-post-badge-wrap d-flex align-items-center gap-2 mb-2 flex-wrap" id="qa-badge-wrap-<?= $postId ?>">
                    <span class="qa-pill-main">
                        <i class="bi bi-patch-question-fill"></i> Tanya Jawab
                    </span>
                    <?php if ($qaStatus === 'solved'): ?>
                    <span class="qa-pill-status-solved" id="qa-status-pill-<?= $postId ?>" title="Sudah ada jawaban yang diterima">
                        <i class="bi bi-check-circle-fill"></i> Solved
                    </span>
                    <?php elseif ($qaStatus === 'closed'): ?>
                    <span class="qa-pill-status-closed" id="qa-status-pill-<?= $postId ?>" title="Pembuat menutup pertanyaan">
                        <i class="bi bi-lock-fill"></i> Closed
                    </span>
                    <?php else: ?>
                    <span class="qa-pill-status-open" id="qa-status-pill-<?= $postId ?>" title="Pertanyaan masih membutuhkan jawaban">
                        <i class="bi bi-record-circle-fill"></i> Open
                    </span>
                    <?php endif; ?>

                    <?php if ($isOwner): ?>
                    <div class="dropdown d-inline-block ms-auto">
                        <button class="btn btn-sm btn-light py-0 px-2 rounded-pill border dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" style="font-size:0.7rem;height:24px;">
                            Status Pertanyaan
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-3 small">
                            <?php if ($qaStatus !== 'closed'): ?>
                            <li>
                                <button type="button" class="dropdown-item py-1.5 text-secondary" onclick="toggleQaPostStatus(<?= $postId ?>, 'closed')">
                                    <i class="bi bi-lock-fill me-1.5 text-muted"></i> Tutup Pertanyaan (Closed)
                                </button>
                            </li>
                            <?php else: ?>
                            <li>
                                <button type="button" class="dropdown-item py-1.5 text-success" onclick="toggleQaPostStatus(<?= $postId ?>, 'open')">
                                    <i class="bi bi-unlock-fill me-1.5 text-success"></i> Buka Pertanyaan (Open)
                                </button>
                            </li>
                            <?php endif; ?>
                        </ul>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                <div class="post-content mt-1 mb-2 text-dark copyable-text" id="post-content-<?= (int)$post['id'] ?>" data-raw-content="<?= htmlspecialchars((string)$post['content'], ENT_QUOTES, 'UTF-8') ?>" style="white-space:pre-wrap;"><?= nl2br(hashtagify(!empty($post['link_url']) ? removeUrlFromText($post['content']) : $post['content'], $rp)) ?></div>
                <?php if ($threadCount > 1 || !empty($post['thread_parent_id'])): ?>
                <?php $threadRootUrl = ($threadRootId > 0 && $threadRootId !== (int)$post['id'] && function_exists('buildPostUrlById')) ? buildPostUrlById($db, $threadRootId, $rp) : $postViewUrl; ?>
                <div class="mb-2">
                    <a href="<?= htmlspecialchars($threadRootUrl, ENT_QUOTES, 'UTF-8') ?>" class="badge rounded-pill text-decoration-none" style="background:#eff6ff;color:#1d4ed8;border:1px solid #bfdbfe;font-size:.7rem;">
                        <i class="bi bi-diagram-2-fill me-1"></i>Lihat Utas Berantai
                    </a>
                </div>
                <?php endif; ?>
                <?= renderPlaceCard($post, $db) ?>
                <?= renderLinkCard($post) ?>
                <?php if (!empty($imagesList)):
                    $resolvedImgs = [];
                    foreach ($imagesList as $rawImg) {
                        $imgUrl = preg_match('~^https?://|^//|^/~', $rawImg) ? $rawImg : ($rp . ltrim($rawImg, '/'));
                        $resolvedImgs[] = $imgUrl;
                    }
                    $imgCount = count($resolvedImgs);
                ?>
                    <?php if ($imgCount === 1): ?>
                    <div class="post-image-container mb-3 overflow-hidden rounded-4 border">
                        <img src="<?= htmlspecialchars($resolvedImgs[0]) ?>" class="img-fluid w-100 js-post-lightbox-img" loading="lazy" style="max-height:420px;object-fit:cover;cursor:zoom-in;">
                    </div>
                    <?php else: ?>
                    <div class="post-multi-gallery mb-3 d-grid gap-1" style="grid-template-columns:repeat(2,minmax(0,1fr));border-radius:16px;overflow:hidden;">
                        <?php foreach (array_slice($resolvedImgs, 0, 4) as $gIdx => $gUrl):
                            $extraMore = ($gIdx === 3 && $imgCount > 4) ? ($imgCount - 4) : 0;
                        ?>
                        <div class="position-relative overflow-hidden border bg-light" style="aspect-ratio:1/1;">
                            <img src="<?= htmlspecialchars($gUrl) ?>" class="w-100 h-100 js-post-lightbox-img" loading="lazy" style="object-fit:cover;cursor:zoom-in;">
                            <?php if ($extraMore > 0): ?>
                            <div class="position-absolute inset-0 d-flex align-items-center justify-content-center fw-bold text-white" style="inset:0;background:rgba(15,23,42,.55);font-size:1.15rem;pointer-events:none;">+<?= $extraMore ?></div>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                <?php endif; ?>
                <?php
                $rawSticker = trim((string)($post['sticker_path'] ?? ''));
                if ($rawSticker !== '' && str_starts_with($rawSticker, 'stickers/')): ?>
                    <div class="mb-3">
                        <img src="<?= htmlspecialchars($rp . ltrim($rawSticker, '/')) ?>" alt="Sticker" loading="lazy" style="max-width:160px;max-height:160px;border-radius:12px;object-fit:contain;">
                    </div>
                <?php endif; ?>

                <?= renderPollHtml($post, $db, $preloadedPoll, $hasPreloadedPoll) ?>

                <div class="d-flex align-items-center gap-2 mb-2 flex-wrap" style="max-width:450px;">
                    <button onclick="likePost(<?= $post['id'] ?>)" class="btn-action like-btn <?= $is_liked ? 'active' : '' ?>" id="like-btn-<?= $post['id'] ?>">
                        <i class="bi <?= $is_liked ? 'bi-heart-fill' : 'bi-heart' ?>"></i>
                        <span class="count"><?= formatCompactCount($like_count) ?></span>
                    </button>
                    <?php if ($isQaPost): ?>
                        <?php if ($isOwner): ?>
                            <button class="btn btn-sm btn-outline-purple rounded-pill py-1 px-3 fw-bold" onclick="toggleComments(<?= $post['id'] ?>)" title="Lihat Jawaban">
                                <i class="bi bi-chat-left-text-fill me-1"></i><?= formatCompactCount($total_cmt) ?> Jawaban
                            </button>
                        <?php elseif ($qaStatus === 'closed'): ?>
                            <button class="btn btn-sm btn-light text-muted rounded-pill py-1 px-3 border" onclick="toggleComments(<?= $post['id'] ?>)">
                                <i class="bi bi-lock-fill me-1"></i>Ditutup (<?= formatCompactCount($total_cmt) ?>)
                            </button>
                        <?php elseif ($userHasAnswered): ?>
                            <button class="btn btn-sm btn-outline-success rounded-pill py-1 px-3 fw-semibold" onclick="toggleComments(<?= $post['id'] ?>)">
                                <i class="bi bi-check-circle-fill me-1"></i>Jawaban Terkirim (<?= formatCompactCount($total_cmt) ?>)
                            </button>
                        <?php elseif ($currentUserId > 0): ?>
                            <button class="qa-btn-answer" onclick="openQaAnswerSection(<?= $post['id'] ?>)" title="Beri jawaban untuk pertanyaan ini">
                                <i class="bi bi-reply-fill"></i> Jawab Pertanyaan
                            </button>
                            <button class="btn-action comment-trigger" onclick="toggleComments(<?= $post['id'] ?>)" title="Lihat Jawaban">
                                <i class="bi bi-chat-left-text"></i>
                                <span class="count"><?= formatCompactCount($total_cmt) ?></span>
                            </button>
                        <?php else: ?>
                            <button class="qa-btn-answer" onclick="showAuthModal()" title="Login untuk menjawab">
                                <i class="bi bi-reply-fill"></i> Jawab Pertanyaan
                            </button>
                            <button class="btn-action comment-trigger" onclick="toggleComments(<?= $post['id'] ?>)">
                                <i class="bi bi-chat-left-text"></i>
                                <span class="count"><?= formatCompactCount($total_cmt) ?></span>
                            </button>
                        <?php endif; ?>
                    <?php else: ?>
                        <button class="btn-action comment-trigger" onclick="toggleComments(<?= $post['id'] ?>)">
                            <i class="bi bi-chat"></i>
                            <span class="count"><?= formatCompactCount($total_cmt) ?></span>
                        </button>
                    <?php endif; ?>
                    <button onclick="repostPost(<?= $post['id'] ?>)" class="btn-action repost-btn <?= $is_reposted ? 'active' : '' ?>" id="repost-btn-<?= $post['id'] ?>" title="Repost">
                        <i class="bi bi-repeat"></i>
                        <span class="count"><?= formatCompactCount($repost_count) ?></span>
                    </button>
                    <button onclick="bookmarkPost(<?= $post['id'] ?>)" class="btn-action bookmark-btn <?= $is_bookmarked ? 'active' : '' ?>" id="bookmark-btn-<?= $post['id'] ?>" title="Bookmark">
                        <i class="bi <?= $is_bookmarked ? 'bi-bookmark-fill' : 'bi-bookmark' ?>"></i>
                    </button>
                    <a href="<?= $rp ?>dm/?with=<?= urlencode($post['username']) ?>" class="btn-action" title="Send DM" onclick="return checkAuth(event)">
                        <i class="bi bi-send"></i>
                    </a>
                    <?php if ($showOwnerViews): ?>
                    <span class="btn-action text-muted" style="cursor:default;font-size:.76rem;" title="Tayangan Postingan">
                        <i class="bi bi-bar-chart-line"></i>
                        <span class="count"><?= formatCompactCount($viewsCount) ?></span>
                    </span>
                    <?php endif; ?>
                </div>

                <div class="comment-section" id="comments-post-<?= $post['id'] ?>" style="display:none;">
                    <?php if ($isQaPost): ?>
                    <div class="d-flex align-items-center justify-content-between mb-2 pb-1 border-bottom">
                        <h6 class="fw-bold mb-0 text-dark small"><i class="bi bi-chat-dots-fill text-purple me-1.5"></i> Jawaban (<?= $total_cmt ?>)</h6>
                        <span class="text-muted small" style="font-size:0.75rem;">Mode Tanya Jawab</span>
                    </div>
                    <?php endif; ?>

                    <div class="comment-thread"><?= renderThreadedComments($cbp, 0, (int)$post['id'], 0, $isQaPost, $isOwner, $qaStatus) ?></div>

                    <?php if ($isQaPost): ?>
                        <?php if ($qaStatus === 'closed'): ?>
                            <div class="alert alert-secondary border-0 rounded-4 py-2 px-3 small my-2 text-center text-muted">
                                <i class="bi bi-lock-fill me-1"></i> Pertanyaan ini telah ditutup oleh penanya. Tidak menerima jawaban baru.
                            </div>
                        <?php elseif ($isOwner): ?>
                            <div class="p-2.5 bg-light rounded-4 border my-2 text-center text-muted small">
                                <i class="bi bi-info-circle text-primary me-1"></i> Anda adalah pemilik pertanyaan ini. Pilih jawaban yang membantu untuk dijadikan <strong>Solusi</strong>.
                            </div>
                        <?php elseif ($userHasAnswered): ?>
                            <div class="p-2.5 bg-light rounded-4 border my-2 text-center text-success small">
                                <i class="bi bi-check-circle-fill me-1"></i> Anda sudah mengirimkan jawaban untuk pertanyaan ini. (1 jawaban per pengguna)
                            </div>
                        <?php else: ?>
                            <form method="POST" action="<?= $rp ?>api/comment.php" class="qa-answer-box p-3 bg-light rounded-4 border mt-2" onsubmit="return checkAuth(event)">
                                <?= csrfField() ?>
                                <input type="hidden" name="post_id" value="<?= $post['id'] ?>">
                                <input type="hidden" name="parent_id" value="">
                                <label class="form-label small fw-bold text-dark mb-1" for="qa-input-<?= $post['id'] ?>">
                                    <i class="bi bi-pencil-square text-purple me-1"></i> Tulis Jawaban Anda:
                                </label>
                                <textarea name="comment_content" id="qa-input-<?= $post['id'] ?>" class="form-control bg-white border-1 rounded-3 mb-2" rows="3" placeholder="Tulis jawaban yang jelas dan membantu untuk penanya..." required autocomplete="off"></textarea>
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="text-muted small" style="font-size:0.72rem;"><i class="bi bi-shield-check me-1"></i>Satu jawaban per pengguna</span>
                                    <button type="submit" name="create_comment" class="btn btn-sm btn-primary rounded-pill px-3 py-1.5 fw-bold">
                                        <i class="bi bi-send-fill me-1"></i> Kirim Jawaban
                                    </button>
                                </div>
                            </form>
                        <?php endif; ?>
                    <?php else: ?>
                        <form method="POST" action="<?= $rp ?>api/comment.php" class="root-comment-form d-flex gap-2 align-items-center mt-3" onsubmit="return checkAuth(event)">
                            <?= csrfField() ?>
                            <input type="hidden" name="post_id" value="<?= $post['id'] ?>">
                            <input type="hidden" name="parent_id" value="">
                            <div class="root-avatar"><?= getAvatarHtml($_SESSION['username'] ?? '?', $_SESSION['avatar_url'] ?? '', 30) ?></div>
                            <input type="text" name="comment_content" id="comment-input-<?= $post['id'] ?>" class="root-comment-input" placeholder="Add a comment..." required autocomplete="off">
                            <button name="create_comment" class="btn-send-comment"><i class="bi bi-send-fill"></i></button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php return ob_get_clean();
}
