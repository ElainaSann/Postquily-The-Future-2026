<?php
require_once __DIR__ . '/laman_bridge.php';

$root_path    = $root_path    ?? '';
$current_page = $current_page ?? 'home';
$page_title   = $page_title   ?? 'Postquily';
$api_path     = $api_path     ?? 'api/';
$lamanLoginUrl = resolveLamanOrderBaseUrl(null, $db) . '/login';

$notif_count = 0;
$dm_count    = 0;
$headerQlStatus = null;
$header_checkin_pending = false;
$sidebar_inbox_contacts = [];
$sidebar_user_email = '';
if (isset($_SESSION['user_id'])) {
    $sidebar_uid = (int)$_SESSION['user_id'];
    $notif_count = getUnreadNotifCount($db, $sidebar_uid);
    $dm_count    = getUnreadDmCount($db, $sidebar_uid);
    if (function_exists('getUserQlStatus')) {
        $headerQlStatus = getUserQlStatus($db, $sidebar_uid);
        $header_checkin_pending = (($headerQlStatus['last_checkin_date'] ?? '') !== getQlTodayDate($db, $sidebar_uid));
    }
    try {
        $uEmailStmt = $db->prepare('SELECT email FROM users WHERE id = :id LIMIT 1');
        if ($uEmailStmt) {
            $uEmailStmt->bindValue(':id', $sidebar_uid, SQLITE3_INTEGER);
            $uEmailRow = $uEmailStmt->execute()->fetchArray(SQLITE3_ASSOC);
            if ($uEmailRow && !empty($uEmailRow['email'])) {
                $sidebar_user_email = (string)$uEmailRow['email'];
            }
        }
        $inboxStmt = $db->prepare('
            SELECT
                u.id AS peer_id,
                u.username AS peer_username,
                u.avatar_url AS peer_avatar,
                m.content AS last_content,
                m.created_at AS last_at,
                (SELECT COUNT(*) FROM messages um WHERE um.sender_id = u.id AND um.receiver_id = :uid3 AND um.is_read = 0) AS unread_count
            FROM messages m
            JOIN users u ON u.id = CASE WHEN m.sender_id = :uid1 THEN m.receiver_id ELSE m.sender_id END
            WHERE m.id IN (
                SELECT MAX(id)
                FROM messages
                WHERE sender_id = :uid2 OR receiver_id = :uid4
                GROUP BY CASE WHEN sender_id = :uid5 THEN receiver_id ELSE sender_id END
            )
            ORDER BY m.id DESC
            LIMIT 3
        ');
        if ($inboxStmt) {
            foreach ([':uid1', ':uid2', ':uid3', ':uid4', ':uid5'] as $p) {
                $inboxStmt->bindValue($p, $sidebar_uid, SQLITE3_INTEGER);
            }
            $inboxRes = $inboxStmt->execute();
            while ($inboxRes && ($row = $inboxRes->fetchArray(SQLITE3_ASSOC))) {
                $sidebar_inbox_contacts[] = $row;
            }
        }
    } catch (Throwable) {
        $sidebar_inbox_contacts = [];
    }
}
$effective_lang = function_exists('getEffectiveLanguage') ? getEffectiveLanguage($db) : 'id';
$effective_tz = function_exists('getEffectiveTimezone') ? getEffectiveTimezone() : 'Asia/Jakarta';

$siteUrl = function_exists('getSiteUrl') ? getSiteUrl() : 'https://postquily.com';
$pageTitleClean = trim((string)($page_title ?? ''));
if ($pageTitleClean === '' || $pageTitleClean === 'Home') {
    $seoTitle = 'Postquily';
} else {
    $seoTitle = $pageTitleClean;
}

$seoDesc = trim((string)($meta_description ?? ''));
if ($seoDesc === '') {
    $seoDesc = 'Postquily adalah platform media sosial untuk berbagi cerita, berdiskusi di faksi, check-in harian, dan berinteraksi secara real-time.';
}
$seoDesc = function_exists('mb_strimwidth') ? mb_strimwidth(strip_tags($seoDesc), 0, 160, '...') : substr(strip_tags($seoDesc), 0, 160);

$seoCanonical = trim((string)($canonical_url ?? ''));
if ($seoCanonical === '') {
    $reqUri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $seoCanonical = $siteUrl . rtrim($reqUri, '/');
    if ($seoCanonical === $siteUrl) {
        $seoCanonical .= '/';
    }
}

$seoOgType = !empty($og_type) ? (string)$og_type : 'website';

$seoOgImage = trim((string)($og_image ?? ''));
if ($seoOgImage === '') {
    $seoOgImage = $siteUrl . '/logo.png';
} elseif (!preg_match('~^https?://~i', $seoOgImage)) {
    $seoOgImage = $siteUrl . '/' . ltrim($seoOgImage, '/');
}

$isNoIndex = !empty($noindex) || (isset($current_page) && in_array($current_page, ['admin', 'security', 'settings'], true));
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($effective_lang) ?>" prefix="og: https://ogp.me/ns#">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="csrf-token" content="<?= htmlspecialchars(getCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <title><?= htmlspecialchars($seoTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <meta name="title" content="<?= htmlspecialchars($seoTitle, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="description" content="<?= htmlspecialchars($seoDesc, ENT_QUOTES, 'UTF-8') ?>">
    <?php if (!empty($meta_keywords)): ?>
    <meta name="keywords" content="<?= htmlspecialchars((string)$meta_keywords, ENT_QUOTES, 'UTF-8') ?>">
    <?php endif; ?>
    <?php if (!empty($meta_author)): ?>
    <meta name="author" content="<?= htmlspecialchars((string)$meta_author, ENT_QUOTES, 'UTF-8') ?>">
    <?php endif; ?>
    <?php if ($isNoIndex): ?>
    <meta name="robots" content="noindex, nofollow">
    <?php else: ?>
    <meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1">
    <?php endif; ?>
    <link rel="canonical" href="<?= htmlspecialchars($seoCanonical, ENT_QUOTES, 'UTF-8') ?>">

    <!-- Open Graph / Facebook / WhatsApp -->
    <meta property="og:type" content="<?= htmlspecialchars($seoOgType, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:url" content="<?= htmlspecialchars($seoCanonical, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:site_name" content="Postquily">
    <meta property="og:title" content="<?= htmlspecialchars($seoTitle, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:description" content="<?= htmlspecialchars($seoDesc, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:image" content="<?= htmlspecialchars($seoOgImage, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:locale" content="<?= $effective_lang === 'en' ? 'en_US' : 'id_ID' ?>">

    <!-- Twitter / X -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:url" content="<?= htmlspecialchars($seoCanonical, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="twitter:title" content="<?= htmlspecialchars($seoTitle, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="twitter:description" content="<?= htmlspecialchars($seoDesc, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="twitter:image" content="<?= htmlspecialchars($seoOgImage, ENT_QUOTES, 'UTF-8') ?>">

    <?php if (!empty($json_ld)): ?>
    <!-- Structured Data (JSON-LD) -->
    <script type="application/ld+json">
    <?= json_encode($json_ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?>
    </script>
    <?php endif; ?>
    <script<?= function_exists('cspNonce') ? ' nonce="' . htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') . '"' : '' ?>>
    window.POSTQUILY_CSRF = <?= json_encode(getCsrfToken(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    window.getCsrfToken = function() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return (meta && meta.getAttribute('content')) || window.POSTQUILY_CSRF || '';
    };
    window.PQ_EFFECTIVE_LANG = <?= json_encode($effective_lang) ?>;
    window.PQ_EFFECTIVE_TZ = <?= json_encode($effective_tz) ?>;
    /**
     * Pre-downscale static images to WebP (max shorter side = targetShortSide) before upload.
     * Animated GIFs are returned unchanged so animation is preserved.
     */
    window.pqPrepareWebpFile = function(file, targetShortSide) {
        if (!file || !file.type || !file.type.startsWith('image/') || file.type === 'image/gif' || !targetShortSide) {
            return Promise.resolve(file);
        }
        return new Promise(function(resolve) {
            var objectUrl = URL.createObjectURL(file);
            var img = new Image();
            img.onload = function() {
                try {
                    var w = img.naturalWidth || img.width;
                    var h = img.naturalHeight || img.height;
                    if (!w || !h) {
                        URL.revokeObjectURL(objectUrl);
                        resolve(file);
                        return;
                    }
                    var shortSide = Math.min(w, h);
                    var dstW = w;
                    var dstH = h;
                    if (shortSide > targetShortSide) {
                        var scale = targetShortSide / shortSide;
                        dstW = Math.max(1, Math.round(w * scale));
                        dstH = Math.max(1, Math.round(h * scale));
                    }
                    var canvas = document.createElement('canvas');
                    canvas.width = dstW;
                    canvas.height = dstH;
                    var ctx = canvas.getContext('2d');
                    if (!ctx || !canvas.toBlob) {
                        URL.revokeObjectURL(objectUrl);
                        resolve(file);
                        return;
                    }
                    ctx.drawImage(img, 0, 0, dstW, dstH);
                    canvas.toBlob(function(blob) {
                        URL.revokeObjectURL(objectUrl);
                        if (!blob || blob.type !== 'image/webp') {
                            resolve(file);
                            return;
                        }
                        var baseName = (file.name || 'image').replace(/\.[^.]+$/, '');
                        resolve(new File([blob], baseName + '.webp', { type: 'image/webp', lastModified: Date.now() }));
                    }, 'image/webp', 0.82);
                } catch (err) {
                    URL.revokeObjectURL(objectUrl);
                    resolve(file);
                }
            };
            img.onerror = function() {
                URL.revokeObjectURL(objectUrl);
                resolve(file);
            };
            img.src = objectUrl;
        });
    };
    </script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/notyf@3/notyf.min.css">
    <link rel="stylesheet" href="<?= htmlspecialchars($root_path) ?>assets/css/postquily.css?v=<?= filemtime(ROOT . '/assets/css/postquily.css') ?>">
</head>
<body>

<div id="iosNotif" class="ios-notification" onclick="event.stopPropagation()">
    <div class="ios-icon" id="iosIconBox"><i class="bi bi-bell-fill"></i></div>
    <div class="ios-content">
        <div class="ios-title"><span class="notif-type" id="iosType">Postquily</span><span class="ios-time" id="iosTime">baru</span></div>
        <div id="iosMsg" class="ios-body">Notifikasi baru...</div>
    </div>
    <button class="ios-close" onclick="dismissIosNotif()">&times;</button>
</div>

<div id="aiMigrationNotif" class="ios-notification ios-notification-ai" onclick="event.stopPropagation()" role="dialog" aria-labelledby="aiNotifTitle">
    <div class="ios-icon ai-icon" aria-hidden="true">
        <svg xmlns="http://www.w3.org/2000/svg" width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9.937 15.5A2 2 0 0 0 8.5 14.063l-6.135-1.582a.5.5 0 0 1 0-.962L8.5 9.936A2 2 0 0 0 9.937 8.5l1.582-6.135a.5.5 0 0 1 .963 0L14.063 8.5A2 2 0 0 0 15.5 9.937l6.135 1.581a.5.5 0 0 1 0 .964L15.5 14.063a2 2 0 0 0-1.437 1.437l-1.582 6.135a.5.5 0 0 1-.963 0z"/><path d="M20 3v4"/><path d="M22 5h-4"/><path d="M4 17v2"/><path d="M5 18H3"/></svg>
    </div>
    <div class="ios-content">
        <div class="ios-title align-items-center gap-2" style="padding-right:26px;">
            <span class="notif-type" id="aiNotifTitle">Postquily AI</span>
            <div class="ai-notif-lang ms-auto" role="group" aria-label="Language switch">
                <button type="button" id="aiLangBtnId" class="active" onclick="setAiMigrationLang('id')">ID</button>
                <button type="button" id="aiLangBtnEn" onclick="setAiMigrationLang('en')">EN</button>
            </div>
        </div>
        <div id="aiNotifBody" class="ios-body" style="font-size:.83rem;line-height:1.45;"></div>
        <div class="ai-notif-actions">
            <a id="aiNotifLoginBtn" href="<?= htmlspecialchars($lamanLoginUrl, ENT_QUOTES, 'UTF-8') ?>" class="ai-notif-cta">
                <span id="aiNotifLoginText">Login ke LamanKita</span>
                <i class="bi bi-box-arrow-up-right"></i>
            </a>
            <button type="button" id="aiNotifCloseText" class="ai-notif-dismiss" onclick="closeAiMigrationNotif()">Tutup</button>
        </div>
    </div>
    <button type="button" class="ios-close" onclick="closeAiMigrationNotif()" aria-label="Close">&times;</button>
</div>

<!-- Incoming Ping Call Modal (Telepon Masuk DM) -->
<div id="incomingPingCallModal" class="ping-call-backdrop" role="dialog" aria-modal="true" aria-labelledby="pingCallerName">
    <div class="ping-call-card" onclick="event.stopPropagation()">
        <div class="ping-call-header">
            <i class="bi bi-telephone-fill"></i> Panggilan Masuk (Ping DM)
        </div>
        <div class="ping-avatar-wrap">
            <div id="pingCallerAvatarContainer" style="position:relative;z-index:2;display:flex;align-items:center;justify-content:center;">
                <div class="ping-avatar-img modern-avatar" id="pingCallerAvatarFallback" style="font-size:2rem;">?</div>
                <img id="pingCallerAvatarImg" src="" alt="Caller" class="ping-avatar-img d-none">
            </div>
        </div>
        <h4 id="pingCallerName" class="ping-call-name">@username</h4>
        <div class="ping-call-status" id="pingCallStatusText">
            <span class="ping-ringing-dot"></span> Memanggil Anda di DM...
        </div>
        <div class="ping-call-actions">
            <!-- Tombol Tolak -->
            <button type="button" class="ping-btn ping-btn-decline" id="pingBtnDecline" onclick="handlePingDeclineClick()" aria-label="Tolak Panggilan">
                <div class="ping-btn-icon">
                    <i class="bi bi-telephone-x-fill"></i>
                </div>
                <span class="ping-btn-label">Tolak</span>
            </button>
            <!-- Tombol Terima -->
            <button type="button" class="ping-btn ping-btn-accept" id="pingBtnAccept" onclick="handlePingAcceptClick()" aria-label="Terima Panggilan">
                <div class="ping-btn-icon">
                    <i class="bi bi-telephone-fill"></i>
                </div>
                <span class="ping-btn-label">Terima</span>
            </button>
        </div>
    </div>
</div>

<div id="iosContextMenu" class="ios-context-menu">
    <button class="ios-context-item" onclick="contextCopy()">
        <i class="bi bi-clipboard"></i> Copy
    </button>
    <button class="ios-context-item" onclick="contextPaste()">
        <i class="bi bi-clipboard-plus"></i> Paste
    </button>
    <div id="commentDeleteItem" class="ios-context-item" onclick="contextDeleteComment()" style="display:none;">
        <i class="bi bi-trash3"></i> Delete
    </div>
</div>

<?php 
$appeal_success = $_GET['success'] ?? '';
$appeal_error = $_GET['error'] ?? '';
if ($appeal_success || $appeal_error):
?>
<div class="alert alert-<?= $appeal_success ? 'success' : 'danger' ?> m-3 rounded-4" role="alert">
    <div class="d-flex align-items-center gap-2">
        <i class="bi bi-<?= $appeal_success ? 'check-circle-fill' : 'exclamation-triangle-fill' ?>"></i>
        <?php if ($appeal_success === 'appeal_auto_approved'): ?>
            <strong>Appeal Approved!</strong> Your account has been automatically restored. Welcome back!
        <?php elseif ($appeal_success === 'appeal_submitted'): ?>
            <strong>Appeal Submitted!</strong> Your appeal is pending review. We will get back to you soon.
        <?php elseif ($appeal_error === 'appeal_exists'): ?>
            <strong>Appeal Exists!</strong> You already have a pending appeal.
        <?php elseif ($appeal_error === 'empty_appeal'): ?>
            <strong>Error!</strong> Please provide a reason for your appeal.
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php if (isset($_GET['verified']) && $_GET['verified'] === '1'): ?>
<div class="alert alert-success m-3 rounded-4" role="alert">
    <div class="d-flex align-items-center gap-2">
        <i class="bi bi-check-circle-fill"></i>
        <strong>Email Verified!</strong> Your email has been successfully verified. You can now log in.
    </div>
</div>
<?php endif; ?>

<?php if (isset($_GET['verify_error'])): ?>
<div class="alert alert-danger m-3 rounded-4" role="alert">
    <div class="d-flex align-items-center gap-2">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <strong>Verification Failed:</strong> <?= htmlspecialchars($_GET['verify_error']) ?>
    </div>
</div>
<?php endif; ?>

<?php if (isset($_GET['otp_pending']) && !isset($_SESSION['user_id'])): ?>
<div class="alert alert-info m-3 rounded-4" role="alert">
    <div class="d-flex align-items-center gap-2">
        <i class="bi bi-envelope-check-fill"></i>
        <strong>Kode verifikasi sudah dikirim!</strong> Cek email kamu untuk kode OTP 6 digit.
    </div>
</div>
<?php endif; ?>

<?php if (isset($_SESSION['suspended']) && $_SESSION['suspended']): ?>
<div class="alert alert-danger m-3 rounded-4" role="alert">
    <div class="d-flex align-items-center gap-2">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <div>
            <strong>Your account has been suspended!</strong>
            <p class="mb-0 small">This is due to violating our content policy. You may submit an appeal to restore your account.</p>
        </div>
    </div>
    <button class="btn btn-danger btn-sm mt-2" data-bs-toggle="modal" data-bs-target="#appealModal">
        <i class="bi bi-gavel"></i> Submit Appeal
    </button>
</div>
<?php endif; ?>

<!-- Appeal Modal -->
<div class="modal fade" id="appealModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-gavel"></i> Submit Appeal</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="<?= htmlspecialchars($api_path, ENT_QUOTES, 'UTF-8') ?>submit_appeal.php">
                <?= csrfField() ?>
                <div class="modal-body">
                    <p class="text-muted">Your account has been suspended due to violating our content policy. Please explain why you should be allowed back.</p>
                    <div class="mb-3">
                        <label class="form-label">Appeal Reason</label>
                        <textarea name="appeal_reason" class="form-control" rows="4" placeholder="Please explain your situation..." required></textarea>
                        <small class="text-muted">Your appeal will be reviewed by an administrator.</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-send"></i> Submit Appeal</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if (isset($_SESSION['show_appeal'])): ?>
<script<?= function_exists('cspNonce') ? ' nonce="' . htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') . '"' : '' ?>>
document.addEventListener('DOMContentLoaded', function() {
    var appealModal = new bootstrap.Modal(document.getElementById('appealModal'));
    appealModal.show();
});
</script>
<?php 
unset($_SESSION['show_appeal']); 
endif; ?>

<div class="main-container">
<?php
$sbGroupExploreOpen = in_array($current_page, ['explore', 'factions', 'leaderboard'], true);
$sbGroupActivityOpen = in_array($current_page, ['chat', 'checkin', 'quest'], true);
$sbGroupServicesOpen = in_array($current_page, ['member', 'support'], true);
$sbGroupAccountOpen = in_array($current_page, ['bookmarks', 'profile', 'admin'], true);
$sbHomeActive = ($current_page === 'home');
$sbRoleLabel = strtolower((string)($_SESSION['role'] ?? 'user')) === 'superadmin'
    ? 'Super Admin'
    : (strtolower((string)($_SESSION['role'] ?? 'user')) === 'admin' ? 'Admin' : 'Member');
$sbUserSubtitle = $sidebar_user_email !== '' ? $sidebar_user_email : $sbRoleLabel;
?>
<aside class="sidebar-left pq-sb d-none d-sm-flex flex-column justify-content-between" aria-label="Navigasi Utama">
    <div class="pq-sb-top">
        <!-- Brand Header -->
        <a href="<?= $root_path ?>index.php" class="pq-sb-brand">
            <img src="<?= $root_path ?>logo.png" alt="Postquily" class="pq-sb-brand-logo">
            <div class="pq-sb-brand-text">
                <span class="pq-sb-brand-name">Postquily</span>
                <span class="pq-sb-brand-sub">Social Community Platform</span>
            </div>
        </a>

        <div class="pq-sb-divider"></div>

        <!-- Primary Nav -->
        <nav class="pq-sb-nav">
            <a href="<?= $root_path ?>index.php" class="pq-sb-item pq-sb-primary<?= $sbHomeActive ? ' is-active' : '' ?>" title="Home">
                <i class="bi bi-house-door<?= $sbHomeActive ? '-fill' : '' ?>"></i>
                <span class="pq-sb-label">Home</span>
            </a>

            <!-- Group: Jelajahi -->
            <div class="pq-sb-group<?= $sbGroupExploreOpen ? ' is-open' : '' ?>">
                <button type="button" class="pq-sb-item pq-sb-group-toggle" aria-expanded="<?= $sbGroupExploreOpen ? 'true' : 'false' ?>" title="Jelajahi">
                    <i class="bi bi-grid"></i>
                    <span class="pq-sb-label">Jelajahi</span>
                    <i class="bi bi-chevron-down pq-sb-chevron"></i>
                </button>
                <div class="pq-sb-submenu">
                    <a href="<?= $root_path ?>explore/" class="pq-sb-subitem<?= $current_page === 'explore' ? ' is-active' : '' ?>" title="Explore">
                        <i class="bi bi-compass"></i><span>Explore</span>
                    </a>
                    <a href="#" class="pq-sb-subitem" data-bs-toggle="modal" data-bs-target="#searchModal" title="Search">
                        <i class="bi bi-search"></i><span>Search</span>
                    </a>
                    <a href="<?= $root_path ?>factions/" class="pq-sb-subitem<?= $current_page === 'factions' ? ' is-active' : '' ?>" title="Factions">
                        <i class="bi bi-shield-shaded"></i><span>Factions</span>
                    </a>
                    <a href="<?= $root_path ?>leaderboard/" class="pq-sb-subitem<?= $current_page === 'leaderboard' ? ' is-active' : '' ?>" title="Leaderboard">
                        <i class="bi bi-trophy<?= $current_page === 'leaderboard' ? '-fill' : '' ?>"></i><span>Leaderboard</span>
                    </a>
                </div>
            </div>

            <!-- Group: Aktivitas -->
            <div class="pq-sb-group<?= $sbGroupActivityOpen ? ' is-open' : '' ?>">
                <button type="button" class="pq-sb-item pq-sb-group-toggle" aria-expanded="<?= $sbGroupActivityOpen ? 'true' : 'false' ?>" title="Aktivitas">
                    <i class="bi bi-pie-chart"></i>
                    <span class="pq-sb-label">Aktivitas</span>
                    <?php if ($header_checkin_pending): ?><span class="pq-sb-dot-amber" title="Check-in tersedia"></span><?php endif; ?>
                    <i class="bi bi-chevron-down pq-sb-chevron"></i>
                </button>
                <div class="pq-sb-submenu">
                    <a href="<?= $root_path ?>chat/" class="pq-sb-subitem<?= $current_page === 'chat' ? ' is-active' : '' ?>" title="Public Chat">
                        <i class="bi bi-chat-quote"></i><span>Public Chat</span>
                    </a>
                    <a href="<?= $root_path ?>checkin/" class="pq-sb-subitem<?= $current_page === 'checkin' ? ' is-active' : '' ?>" title="Check-in">
                        <i class="bi bi-calendar2-check"></i><span>Check-in</span>
                        <?php if ($header_checkin_pending): ?><span class="pq-sb-pill-warn">!</span><?php endif; ?>
                    </a>
                    <a href="<?= $root_path ?>quest/" class="pq-sb-subitem<?= $current_page === 'quest' ? ' is-active' : '' ?>" title="Daily Quest">
                        <?= function_exists('getQlOriginalIconSvg') ? getQlOriginalIconSvg(16, $current_page === 'quest' ? 'nav-active' : 'nav') : '<i class="bi bi-award"></i>' ?><span>Daily Quest</span>
                    </a>
                </div>
            </div>

            <!-- Group: Layanan -->
            <div class="pq-sb-group<?= $sbGroupServicesOpen ? ' is-open' : '' ?>">
                <button type="button" class="pq-sb-item pq-sb-group-toggle" aria-expanded="<?= $sbGroupServicesOpen ? 'true' : 'false' ?>" title="Layanan">
                    <i class="bi bi-bag"></i>
                    <span class="pq-sb-label">Layanan</span>
                    <i class="bi bi-chevron-down pq-sb-chevron"></i>
                </button>
                <div class="pq-sb-submenu">
                    <a href="#" class="pq-sb-subitem js-ai-notif-trigger" onclick="event.preventDefault(); openAiMigrationNotif();" title="Postquily AI">
                        <i class="bi bi-stars"></i><span>Postquily AI</span>
                    </a>
                    <a href="<?= $root_path ?>member/" class="pq-sb-subitem<?= $current_page === 'member' ? ' is-active' : '' ?>" title="Member">
                        <i class="bi bi-award<?= $current_page === 'member' ? '-fill' : '' ?>"></i><span>Member</span>
                    </a>
                    <a href="<?= $root_path ?>support/" class="pq-sb-subitem<?= $current_page === 'support' ? ' is-active' : '' ?>" title="Support">
                        <i class="bi bi-life-preserver"></i><span>Support</span>
                    </a>
                </div>
            </div>

            <?php if (isset($_SESSION['user_id'])): ?>
            <!-- Group: Akun -->
            <div class="pq-sb-group<?= $sbGroupAccountOpen ? ' is-open' : '' ?>">
                <button type="button" class="pq-sb-item pq-sb-group-toggle" aria-expanded="<?= $sbGroupAccountOpen ? 'true' : 'false' ?>" title="Akun">
                    <i class="bi bi-people"></i>
                    <span class="pq-sb-label">Akun</span>
                    <i class="bi bi-chevron-down pq-sb-chevron"></i>
                </button>
                <div class="pq-sb-submenu">
                    <a href="<?= $root_path ?>bookmarks/" class="pq-sb-subitem<?= $current_page === 'bookmarks' ? ' is-active' : '' ?>" title="Bookmarks">
                        <i class="bi bi-bookmark<?= $current_page === 'bookmarks' ? '-fill' : '' ?>"></i><span>Bookmarks</span>
                    </a>
                    <a href="<?= $root_path ?>profile/<?= urlencode($_SESSION['username']) ?>" class="pq-sb-subitem<?= $current_page === 'profile' ? ' is-active' : '' ?>" title="Profile">
                        <i class="bi bi-person-circle"></i><span>Profile</span>
                    </a>
                    <?php if (isSuperAdmin()): ?>
                    <a href="<?= $root_path ?>admin/" class="pq-sb-subitem pq-sb-subitem-danger<?= $current_page === 'admin' ? ' is-active' : '' ?>" title="Admin Panel">
                        <i class="bi bi-shield-fill-exclamation"></i><span>Admin</span>
                    </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Direct Links: Notifications & Messages (tablet-friendly & quick access) -->
            <a href="<?= $root_path ?>notifications/" class="pq-sb-item<?= $current_page === 'notifications' ? ' is-active' : '' ?>" title="Notifications">
                <i class="bi bi-bell<?= $notif_count > 0 ? '-fill' : '' ?>"></i>
                <span class="pq-sb-label">Notifications</span>
                <?php if ($notif_count > 0): ?><span class="pq-sb-count"><?= $notif_count > 99 ? '99+' : $notif_count ?></span><?php endif; ?>
            </a>

            <button type="button" class="btn btn-primary w-100 pq-sb-cta d-none d-lg-flex align-items-center justify-content-center gap-2" data-bs-toggle="modal" data-bs-target="#postModal">
                <i class="bi bi-plus-lg"></i><span>New Post</span>
            </button>
            <?php else: ?>
            <a href="#" class="pq-sb-item" data-bs-toggle="modal" data-bs-target="#authModal" title="Login / Daftar">
                <i class="bi bi-person-circle"></i>
                <span class="pq-sb-label">Profile</span>
            </a>
            <button type="button" class="btn btn-primary w-100 pq-sb-cta d-none d-lg-flex align-items-center justify-content-center gap-2" data-bs-toggle="modal" data-bs-target="#authModal">
                <span>Join Now</span>
            </button>
            <?php endif; ?>
        </nav>
    </div>

    <div class="pq-sb-bottom">
        <?php if (isset($_SESSION['user_id'])): ?>
        <!-- Inbox Section -->
        <div class="pq-sb-inbox d-none d-lg-block">
            <div class="pq-sb-inbox-head">
                <span class="pq-sb-inbox-title">Inbox</span>
                <div class="d-flex align-items-center gap-1">
                    <?php if ($dm_count > 0): ?>
                    <span class="pq-sb-inbox-badge"><?= $dm_count > 99 ? '99+' : $dm_count ?></span>
                    <?php else: ?>
                    <span class="pq-sb-inbox-badge is-zero">0</span>
                    <?php endif; ?>
                    <a href="<?= $root_path ?>dm/" class="pq-sb-inbox-more" title="Buka semua pesan"><i class="bi bi-three-dots-vertical"></i></a>
                </div>
            </div>

            <?php if (!empty($sidebar_inbox_contacts)): ?>
            <div class="pq-sb-inbox-list">
                <?php foreach ($sidebar_inbox_contacts as $ic):
                    $icName = (string)($ic['peer_username'] ?? 'user');
                    $icAvatar = (string)($ic['peer_avatar'] ?? '');
                    $icPreview = trim((string)($ic['last_content'] ?? ''));
                    $icUnread = (int)($ic['unread_count'] ?? 0);
                    if ($icPreview === '') {
                        $icPreview = 'Pesan baru';
                    }
                    $icPreview = function_exists('mb_strimwidth') ? mb_strimwidth($icPreview, 0, 22, '…') : substr($icPreview, 0, 22);
                ?>
                <div class="pq-sb-inbox-row">
                    <a href="<?= $root_path ?>dm/?user=<?= (int)$ic['peer_id'] ?>" class="pq-sb-inbox-user">
                        <div class="pq-sb-inbox-avatar">
                            <?= getAvatarHtml($icName, $icAvatar, 36) ?>
                            <span class="pq-sb-status-dot<?= $icUnread > 0 ? ' is-online' : ' is-idle' ?>"></span>
                        </div>
                        <div class="pq-sb-inbox-meta">
                            <span class="pq-sb-inbox-name">@<?= htmlspecialchars($icName) ?></span>
                            <span class="pq-sb-inbox-preview"><span class="pq-sb-mini-dot<?= $icUnread > 0 ? ' is-online' : ' is-idle' ?>"></span><?= htmlspecialchars($icPreview) ?></span>
                        </div>
                    </a>
                    <a href="<?= $root_path ?>dm/?user=<?= (int)$ic['peer_id'] ?>" class="pq-sb-chat-btn" title="Chat dengan @<?= htmlspecialchars($icName) ?>">
                        <i class="bi bi-chat-dots"></i>
                    </a>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <a href="<?= $root_path ?>dm/" class="pq-sb-inbox-empty">
                <i class="bi bi-chat-left-text"></i>
                <span>Belum ada pesan masuk</span>
            </a>
            <?php endif; ?>
        </div>

        <!-- Bottom Utility Pill Bar -->
        <div class="pq-sb-utils d-none d-lg-flex">
            <a href="<?= $root_path ?>chat/" class="pq-sb-util-pill" title="Public Chat">
                <i class="bi bi-chat-quote"></i>
            </a>
            <a href="<?= $root_path ?>notifications/" class="pq-sb-util-pill pq-sb-util-icon" title="Notifications">
                <i class="bi bi-bell"></i>
                <?php if ($notif_count > 0): ?><span class="pq-sb-util-dot"></span><?php endif; ?>
            </a>
            <a href="<?= $root_path ?>dm/" class="pq-sb-util-pill pq-sb-util-icon" title="Messages">
                <i class="bi bi-envelope"></i>
                <?php if ($dm_count > 0): ?><span class="pq-sb-util-dot"></span><?php endif; ?>
            </a>
            <button type="button" class="pq-sb-util-pill pq-sb-util-icon" data-bs-toggle="modal" data-bs-target="#postModal" title="New Post">
                <i class="bi bi-plus-circle"></i>
            </button>
        </div>

        <!-- User Profile Card -->
        <div class="dropdown pq-sb-profile-wrap">
            <div class="pq-sb-profile-card" data-bs-toggle="dropdown" aria-expanded="false">
                <div class="pq-sb-profile-avatar">
                    <?= getAvatarHtml($_SESSION['username'], $_SESSION['avatar_url'] ?? '', 36) ?>
                    <span class="pq-sb-status-dot is-online"></span>
                </div>
                <div class="pq-sb-profile-info d-none d-lg-flex">
                    <div class="pq-sb-profile-name">
                        <span>@<?= htmlspecialchars($_SESSION['username']) ?></span><?= getAdminCheckmarkHtml($_SESSION['role'] ?? 'user', 13, (int)($headerQlStatus['level'] ?? 1)) ?>
                    </div>
                    <div class="pq-sb-profile-sub text-truncate"><?= htmlspecialchars($sbUserSubtitle) ?></div>
                </div>
                <i class="bi bi-three-dots-vertical pq-sb-profile-more d-none d-lg-inline-flex"></i>
            </div>
            <ul class="dropdown-menu border-0 shadow rounded-4 pq-sb-dropdown">
                <li><a class="dropdown-item" href="<?= $root_path ?>profile/<?= urlencode($_SESSION['username']) ?>"><i class="bi bi-person me-2"></i>View Profile</a></li>
                <li><a class="dropdown-item" href="<?= $root_path ?>bookmarks/"><i class="bi bi-bookmark me-2"></i>Bookmarks</a></li>
                <?php if (isSuperAdmin()): ?>
                <li><a class="dropdown-item" href="<?= $root_path ?>admin/"><i class="bi bi-shield-lock me-2"></i>Admin Panel</a></li>
                <?php endif; ?>
                <li><hr class="dropdown-divider"></li>
                <li><form method="POST"><?= csrfField() ?><button name="logout" class="dropdown-item text-danger"><i class="bi bi-box-arrow-right me-2"></i>Logout</button></form></li>
            </ul>
        </div>
        <?php else: ?>
        <div class="pq-sb-guest-card">
            <button class="btn btn-outline-dark w-100 rounded-pill py-2 fw-semibold" data-bs-toggle="modal" data-bs-target="#authModal">Login</button>
        </div>
        <?php endif; ?>
    </div>
</aside>

<script<?= function_exists('cspNonce') ? ' nonce="' . htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') . '"' : '' ?>>
(function() {
    var toggles = document.querySelectorAll('.pq-sb-group-toggle');
    toggles.forEach(function(btn) {
        btn.addEventListener('click', function() {
            var group = btn.closest('.pq-sb-group');
            if (!group) return;
            var isOpen = group.classList.toggle('is-open');
            btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
    });
})();
</script>

<div class="feed-center<?= !empty($wide_layout) ? ' feed-center-wide' : '' ?>">
<div class="p-3 border-bottom sticky-top d-flex align-items-center justify-content-between gap-2" style="background:rgba(255,255,255,.98);z-index:100;">
    <h5 class="fw-bold mb-0 text-truncate"><?= htmlspecialchars($page_title) ?></h5>
    <button type="button" class="lk-ai-header-btn js-ai-notif-trigger" onclick="openAiMigrationNotif()" title="AI Postquily -> LamanKita" aria-label="Postquily AI">
        <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9.937 15.5A2 2 0 0 0 8.5 14.063l-6.135-1.582a.5.5 0 0 1 0-.962L8.5 9.936A2 2 0 0 0 9.937 8.5l1.582-6.135a.5.5 0 0 1 .963 0L14.063 8.5A2 2 0 0 0 15.5 9.937l6.135 1.581a.5.5 0 0 1 0 .964L15.5 14.063a2 2 0 0 0-1.437 1.437l-1.582 6.135a.5.5 0 0 1-.963 0z"/><path d="M20 3v4"/><path d="M22 5h-4"/><path d="M4 17v2"/><path d="M5 18H3"/></svg>
        <span>AI</span>
    </button>
</div>
