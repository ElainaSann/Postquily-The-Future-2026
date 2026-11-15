<?php
declare(strict_types=1);

require __DIR__ . '/../includes/config.php';
require __DIR__ . '/../includes/functions.php';

$postId = (int)($_GET['post_id'] ?? 0);
if ($postId <= 0) {
    header('Location: ../index.php');
    exit;
}

$stmt = $db->prepare("SELECT id, user_id, link_url FROM posts WHERE id = :id AND COALESCE(status, 'published') = 'published' LIMIT 1");
$stmt->bindValue(':id', $postId, SQLITE3_INTEGER);
$row = $stmt->execute()?->fetchArray(SQLITE3_ASSOC);
if (!$row || empty($row['link_url'])) {
    header('Location: ../index.php');
    exit;
}

$targetUrl = trim((string)$row['link_url']);
if (validatePublicHttpUrl($targetUrl) === null) {
    header('Location: ../index.php');
    exit;
}

$dateKey = gmdate('Y-m-d');
$upPost = $db->prepare('UPDATE posts SET link_clicks = COALESCE(link_clicks, 0) + 1 WHERE id = :id');
if ($upPost) {
    $upPost->bindValue(':id', $postId, SQLITE3_INTEGER);
    @$upPost->execute();
}
$upDaily = $db->prepare('
    INSERT INTO post_analytics_daily (post_id, user_id, date_key, views, link_clicks)
    VALUES (:pid, :uid, :dt, 0, 1)
    ON CONFLICT(post_id, date_key) DO UPDATE SET link_clicks = link_clicks + 1
');
if ($upDaily) {
    $upDaily->bindValue(':pid', $postId, SQLITE3_INTEGER);
    $upDaily->bindValue(':uid', (int)$row['user_id'], SQLITE3_INTEGER);
    $upDaily->bindValue(':dt', $dateKey, SQLITE3_TEXT);
    @$upDaily->execute();
}

header('Location: ' . $targetUrl, true, 302);
exit;
