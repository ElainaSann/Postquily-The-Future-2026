<?php
require '../includes/config.php';
require '../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

$root_path = '';
$offset    = max(0, (int)($_GET['offset'] ?? 0));
$viewerId  = (int)($_SESSION['user_id'] ?? 0);

publishDueScheduledPosts($db);

$stmt = $db->prepare("SELECT posts.*, users.username, users.role, users.avatar_url, users.is_premium, COALESCE(users.ql_level, 1) as ql_level, COALESCE(users.mood_text, '') as mood_text FROM posts JOIN users ON posts.user_id=users.id WHERE COALESCE(posts.status, 'published') = 'published' AND posts.thread_parent_id IS NULL ORDER BY posts.created_at DESC LIMIT :l OFFSET :o");
$stmt->bindValue(':l', POSTS_PER_PAGE, SQLITE3_INTEGER);
$stmt->bindValue(':o', $offset, SQLITE3_INTEGER);
$res  = $stmt->execute();
$rows = [];
while ($p = $res->fetchArray(SQLITE3_ASSOC)) { $rows[] = $p; }
$hasMore = count($rows) === POSTS_PER_PAGE;
$rows = filterMutedPosts($db, $viewerId, $rows);
recordPostImpressions($db, $rows, $viewerId);
$postIds = array_map(static fn (array $r): int => (int)$r['id'], $rows);
$preloaded = preloadPostsMeta($postIds, $viewerId, $db);
$html = '';
foreach ($rows as $p) {
    $pid = (int)$p['id'];
    $html .= renderPostHtml($p, $db, $preloaded[$pid] ?? null);
}
echo json_encode(['html' => $html, 'has_more' => $hasMore]);
