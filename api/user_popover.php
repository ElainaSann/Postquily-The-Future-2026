<?php
require '../includes/config.php';
require '../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

$username = trim((string)($_GET['u'] ?? ''));
if ($username === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Username required']);
    exit;
}

$stmt = $db->prepare('SELECT id, username, role, bio, avatar_url, banner_url, profile_accent, mood_text, ql_level, created_at, hidden_badges FROM users WHERE username = :u LIMIT 1');
$stmt->bindValue(':u', $username);
$user = $stmt->execute()->fetchArray(SQLITE3_ASSOC);

if (!$user) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'User not found']);
    exit;
}

$userId = (int)$user['id'];
$meId = (int)($_SESSION['user_id'] ?? 0);
$isMe = ($meId === $userId);

// Stats
$cPost = $db->prepare('SELECT COUNT(*) FROM posts WHERE user_id = :id AND COALESCE(status, "published") = "published" AND thread_parent_id IS NULL');
$cPost->bindValue(':id', $userId, SQLITE3_INTEGER);
$postCount = (int)$cPost->execute()->fetchArray(SQLITE3_NUM)[0];

$cFers = $db->prepare('SELECT COUNT(*) FROM follows WHERE following_id = :id');
$cFers->bindValue(':id', $userId, SQLITE3_INTEGER);
$followersCount = (int)$cFers->execute()->fetchArray(SQLITE3_NUM)[0];

$cFing = $db->prepare('SELECT COUNT(*) FROM follows WHERE follower_id = :id');
$cFing->bindValue(':id', $userId, SQLITE3_INTEGER);
$followingCount = (int)$cFing->execute()->fetchArray(SQLITE3_NUM)[0];

$isFollowing = false;
if ($meId > 0 && !$isMe) {
    $fStmt = $db->prepare('SELECT 1 FROM follows WHERE follower_id = :me AND following_id = :id LIMIT 1');
    $fStmt->bindValue(':me', $meId, SQLITE3_INTEGER);
    $fStmt->bindValue(':id', $userId, SQLITE3_INTEGER);
    $isFollowing = ((int)$fStmt->execute()->fetchArray(SQLITE3_NUM)[0]) > 0;
}

// Hidden badges
$hiddenBadges = [];
if (!empty($user['hidden_badges'])) {
    $decoded = json_decode($user['hidden_badges'], true);
    if (is_array($decoded)) {
        $hiddenBadges = $decoded;
    }
}

$isDev = in_array(strtolower((string)$user['username']), ['silo', 'rizal'], true) || ($user['role'] ?? '') === 'developer';
$isAdmin = in_array($user['role'], ['admin', 'superadmin'], true);
$isMod = in_array($user['role'], ['moderator', 'super'], true);
$isMedium = ($user['role'] === 'medium');
$isBasic = ($user['role'] === 'basic');

$popoverBadges = [];

if ($isDev && !in_array('developer', $hiddenBadges, true)) {
    $popoverBadges[] = [
        'key' => 'developer',
        'title' => 'Developer Postquily',
        'html' => '<span class="dhc-badge-pill dhc-badge-dev" title="Developer Postquily">' . getRoleBadgeSvg('developer', 14) . '</span>'
    ];
}

if ($isAdmin && !in_array('admin', $hiddenBadges, true)) {
    $popoverBadges[] = [
        'key' => 'admin',
        'title' => 'Admin Postquily',
        'html' => '<span class="dhc-badge-pill dhc-badge-admin" title="Admin Postquily">' . getRoleBadgeSvg('admin', 14) . '</span>'
    ];
} elseif ($isMod && !in_array('moderator', $hiddenBadges, true)) {
    $popoverBadges[] = [
        'key' => 'moderator',
        'title' => 'Moderator Postquily',
        'html' => '<span class="dhc-badge-pill dhc-badge-mod" title="Moderator Postquily">' . getRoleBadgeSvg('moderator', 14) . '</span>'
    ];
} elseif ($isMedium && !in_array('medium', $hiddenBadges, true)) {
    $popoverBadges[] = [
        'key' => 'medium',
        'title' => 'Member Medium',
        'html' => '<span class="dhc-badge-pill dhc-badge-med" title="Member Medium">' . getRoleBadgeSvg('medium', 14) . '</span>'
    ];
} elseif ($isBasic && !in_array('basic', $hiddenBadges, true)) {
    $popoverBadges[] = [
        'key' => 'basic',
        'title' => 'Member Basic',
        'html' => '<span class="dhc-badge-pill dhc-badge-basic" title="Member Basic">' . getRoleBadgeSvg('basic', 14) . '</span>'
    ];
}

if (!in_array('verified', $hiddenBadges, true)) {
    $popoverBadges[] = [
        'key' => 'verified',
        'title' => 'Verified User',
        'html' => '<span class="dhc-badge-pill dhc-badge-verified" title="Verified User"><i class="bi bi-patch-check-fill text-primary"></i></span>'
    ];
}

if (!in_array('early', $hiddenBadges, true)) {
    $popoverBadges[] = [
        'key' => 'early',
        'title' => 'Early User',
        'html' => '<span class="dhc-badge-pill dhc-badge-early" title="Early User"><i class="bi bi-award-fill text-warning"></i></span>'
    ];
}

// Media URLs
$bannerUrl = trim((string)($user['banner_url'] ?? ''));
if ($bannerUrl !== '' && !preg_match('~^https?://|^//|^/~', $bannerUrl)) {
    $bannerUrl = '/' . ltrim($bannerUrl, '/');
}
$profileAccent = trim((string)($user['profile_accent'] ?? ''));
if ($profileAccent === '' || !preg_match('/^#[0-9a-fA-F]{3,8}$/', $profileAccent)) {
    $bannerGradient = 'linear-gradient(135deg, #2563eb 0%, #0f172a 100%)';
} else {
    $bannerGradient = 'linear-gradient(135deg, ' . htmlspecialchars($profileAccent, ENT_QUOTES, 'UTF-8') . ' 0%, #0f172a 100%)';
}

$avatarUrl = trim((string)($user['avatar_url'] ?? ''));
if ($avatarUrl !== '' && !preg_match('~^https?://|^//|^/~', $avatarUrl)) {
    $avatarUrl = '/' . ltrim($avatarUrl, '/');
}

$profileUrl = '/profile/' . rawurlencode((string)$user['username']);
$joinedDate = !empty($user['created_at']) ? date('M Y', strtotime((string)$user['created_at'])) : '-';
$qlLevel = max(1, (int)($user['ql_level'] ?? 1));

ob_start();
?>
<div class="dhc-card">
    <div class="dhc-banner" style="background: <?= $bannerGradient ?>;">
        <?php if (!empty($bannerUrl)): ?>
            <img src="<?= htmlspecialchars($bannerUrl, ENT_QUOTES, 'UTF-8') ?>" class="dhc-banner-img" alt="Banner" loading="lazy">
        <?php endif; ?>
    </div>
    <div class="dhc-avatar-strip">
        <div class="dhc-avatar-box">
            <?php if (!empty($avatarUrl)): ?>
                <img src="<?= htmlspecialchars($avatarUrl, ENT_QUOTES, 'UTF-8') ?>" class="dhc-avatar-img" alt="<?= htmlspecialchars($user['username']) ?>">
            <?php else: ?>
                <div class="dhc-avatar-fallback"><?= strtoupper(substr($user['username'], 0, 1)) ?></div>
            <?php endif; ?>
        </div>
        <?php if (!empty($popoverBadges)): ?>
            <div class="dhc-badges-box">
                <?php foreach ($popoverBadges as $b): ?>
                    <?= $b['html'] ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <div class="dhc-body">
        <div class="dhc-id-row">
            <h5 class="dhc-username mb-0">
                <span>@<?= htmlspecialchars($user['username']) ?></span>
                <?= getAdminCheckmarkHtml($user['role'] ?? 'user', 18, $qlLevel) ?>
            </h5>
            <?php if (!empty($user['mood_text'])): ?>
                <span class="dhc-mood-pill" title="Status"><?= htmlspecialchars($user['mood_text']) ?></span>
            <?php endif; ?>
        </div>
        <div class="dhc-meta-sub">
            <span class="text-capitalize"><?= htmlspecialchars($user['role']) ?></span>
            <span>·</span>
            <span>Bergabung <?= htmlspecialchars($joinedDate) ?></span>
        </div>

        <?php if (!empty($user['bio'])): ?>
        <div class="dhc-bio-card">
            <div class="dhc-section-title">TENTANG SAYA</div>
            <div class="dhc-bio-text"><?= nl2br(htmlspecialchars(function_exists('mb_strimwidth') ? mb_strimwidth((string)$user['bio'], 0, 160, '...') : substr((string)$user['bio'], 0, 160))) ?></div>
        </div>
        <?php endif; ?>

        <div class="dhc-stats-card">
            <div class="dhc-stat-col">
                <div class="dhc-stat-val"><?= formatCompactCount($postCount) ?></div>
                <div class="dhc-stat-label">Posts</div>
            </div>
            <div class="dhc-stat-col">
                <div class="dhc-stat-val"><?= formatCompactCount($followingCount) ?></div>
                <div class="dhc-stat-label">Following</div>
            </div>
            <div class="dhc-stat-col">
                <div class="dhc-stat-val"><?= formatCompactCount($followersCount) ?></div>
                <div class="dhc-stat-label">Followers</div>
            </div>
        </div>

        <div class="dhc-footer-btns">
            <a href="<?= htmlspecialchars($profileUrl, ENT_QUOTES, 'UTF-8') ?>" class="dhc-btn dhc-btn-view">
                <i class="bi bi-person-circle"></i> Lihat Profil
            </a>
            <?php if ($meId > 0 && !$isMe): ?>
                <button type="button" class="dhc-btn dhc-btn-follow <?= $isFollowing ? 'following' : 'unfollow' ?>" onclick="toggleFollow(<?= $userId ?>)" id="follow-btn-<?= $userId ?>">
                    <i class="bi bi-<?= $isFollowing ? 'check-lg' : 'person-plus-fill' ?>"></i>
                    <span><?= $isFollowing ? 'Following' : 'Follow' ?></span>
                </button>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php
$html = ob_get_clean();

echo json_encode([
    'success' => true,
    'html' => $html,
    'username' => $user['username']
]);
