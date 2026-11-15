<?php
$reqPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$isStatusPretty = (preg_match('#^/[^/]+/status/[A-Za-z0-9]{8}/?$#', $reqPath) === 1);
$root_path = $isStatusPretty ? '../../' : '../';
$api_path  = $isStatusPretty ? '../../api/' : '../api/';
$home_url  = $isStatusPretty ? '../../index.php' : '../index.php';
$current_page = 'home'; $page_title = 'Post';
require '../includes/config.php';
require '../includes/functions.php';
require '../includes/auth_handler.php';

if (function_exists('publishDueScheduledPosts')) {
    publishDueScheduledPosts($db);
}

$rawCode = trim((string)($_GET['code'] ?? ''));
$post_id = (int)($_GET['id'] ?? 0);
$post = null;

if ($rawCode !== '' && preg_match('/^[A-Za-z0-9]{8}$/', $rawCode) === 1) {
    $stmt = $db->prepare('SELECT posts.*, users.username, users.role, users.avatar_url, users.mood_text, COALESCE(users.ql_level, 1) as ql_level FROM posts JOIN users ON posts.user_id=users.id WHERE posts.public_code=:code LIMIT 1');
    $stmt->bindValue(':code', $rawCode, SQLITE3_TEXT);
    $post = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
} elseif ($post_id > 0) {
    $stmt = $db->prepare('SELECT posts.*, users.username, users.role, users.avatar_url, users.mood_text, COALESCE(users.ql_level, 1) as ql_level FROM posts JOIN users ON posts.user_id=users.id WHERE posts.id=:id LIMIT 1');
    $stmt->bindValue(':id', $post_id, SQLITE3_INTEGER);
    $post = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
} else {
    header('Location: ' . $home_url); exit;
}

$viewerId = (int)($_SESSION['user_id'] ?? 0);
if (!$post || (((string)($post['status'] ?? 'published')) !== 'published' && (int)$post['user_id'] !== $viewerId)) {
    header('Location: ' . $home_url); exit;
}

// Ensure every post resolves canonically to /{username}/status/{8charcode}
$canonicalPath = function_exists('buildPostPath') ? buildPostPath($post, $db, $root_path) : ($root_path . 'post/?id=' . (int)$post['id']);
if ($rawCode === '' && $post_id > 0 && strpos($canonicalPath, '/status/') !== false) {
    header('Location: ' . $canonicalPath, true, 301);
    exit;
}
if ($rawCode !== '' && isset($_GET['u']) && strcasecmp((string)$_GET['u'], (string)$post['username']) !== 0 && strpos($canonicalPath, '/status/') !== false) {
    header('Location: ' . $canonicalPath, true, 301);
    exit;
}

if (function_exists('recordPostImpressions') && ((string)($post['status'] ?? 'published')) === 'published') {
    recordPostImpressions($db, [$post], $viewerId);
}

$threadRootId = (int)($post['thread_root_id'] ?? 0) ?: (int)$post['id'];
$threadStmt = $db->prepare("SELECT posts.*, users.username, users.role, users.avatar_url, users.mood_text, COALESCE(users.ql_level, 1) as ql_level FROM posts JOIN users ON posts.user_id=users.id WHERE (posts.thread_root_id=:rid OR posts.id=:rid2) AND posts.id != :cur AND COALESCE(posts.status, 'published')='published' ORDER BY posts.thread_order ASC, posts.id ASC");
$threadStmt->bindValue(':rid', $threadRootId, SQLITE3_INTEGER);
$threadStmt->bindValue(':rid2', $threadRootId, SQLITE3_INTEGER);
$threadStmt->bindValue(':cur', (int)$post['id'], SQLITE3_INTEGER);
$threadRes = $threadStmt->execute();
$threadReplies = [];
while ($tr = $threadRes->fetchArray(SQLITE3_ASSOC)) {
    $threadReplies[] = $tr;
}

$page_title = 'Post by @' . $post['username'];

require '../includes/header.php';
?>

<div class="p-2 border-bottom">
    <a href="<?= htmlspecialchars($home_url, ENT_QUOTES, 'UTF-8') ?>" id="postBackBtn" class="btn btn-sm btn-light rounded-pill"><i class="bi bi-arrow-left"></i> Back</a>
</div>

<script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">
document.getElementById('postBackBtn')?.addEventListener('click', function(e) {
    try {
        if (window.history.length > 1 && document.referrer && new URL(document.referrer).origin === window.location.origin) {
            e.preventDefault();
            window.history.back();
        }
    } catch (err) {}
});
</script>

<?= renderPostHtml($post, $db) ?>

<?php if (!empty($threadReplies)): ?>
<div class="px-3 py-2 bg-light border-bottom small fw-bold text-muted">
    <i class="bi bi-link-45deg"></i> Lanjutan Utas Berantai (<?= count($threadReplies) ?>)
</div>
<?php foreach ($threadReplies as $tr): ?>
    <?= renderPostHtml($tr, $db) ?>
<?php endforeach; ?>
<?php endif; ?>

<?php require '../includes/footer.php'; ?>
