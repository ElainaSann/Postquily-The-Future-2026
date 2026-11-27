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
if (isset($_SESSION['user_id'])) {
    $notif_count = getUnreadNotifCount($db, (int)$_SESSION['user_id']);
    $dm_count    = getUnreadDmCount($db, (int)$_SESSION['user_id']);
    if (function_exists('getUserQlStatus')) {
        $headerQlStatus = getUserQlStatus($db, (int)$_SESSION['user_id']);
        $header_checkin_pending = (($headerQlStatus['last_checkin_date'] ?? '') !== getQlTodayDate($db, (int)$_SESSION['user_id']));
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
<div class="sidebar-left d-none d-sm-flex flex-column justify-content-between">
    <div>
        <a href="<?= $root_path ?>index.php" class="brand-logo"><img src="<?= $root_path ?>logo.png" alt="Postquily"></a>

        <a href="<?= $root_path ?>index.php" class="nav-link-item <?= $current_page === 'home' ? 'active-nav' : '' ?>">
            <i class="bi bi-house-door-fill"></i><span>Home</span></a>

        <a href="<?= $root_path ?>explore/" class="nav-link-item <?= $current_page === 'explore' ? 'active-nav' : '' ?>">
            <i class="bi bi-compass"></i><span>Explore</span></a>

        <a href="#" class="nav-link-item" data-bs-toggle="modal" data-bs-target="#searchModal">
            <i class="bi bi-search"></i><span>Search</span></a>

        <a href="<?= $root_path ?>chat/" class="nav-link-item <?= $current_page === 'chat' ? 'active-nav' : '' ?>">
            <i class="bi bi-chat-quote-fill"></i><span>Public Chat</span></a>

        <a href="<?= $root_path ?>factions/" class="nav-link-item <?= $current_page === 'factions' ? 'active-nav' : '' ?>">
            <i class="bi bi-shield-shaded"></i><span>Factions</span></a>

        <a href="<?= $root_path ?>leaderboard/" class="nav-link-item <?= $current_page === 'leaderboard' ? 'active-nav' : '' ?>">
            <i class="bi bi-trophy<?= $current_page === 'leaderboard' ? '-fill' : '' ?>"></i><span>Leaderboard</span></a>

        <a href="<?= $root_path ?>checkin/" class="nav-link-item <?= $current_page === 'checkin' ? 'active-nav' : '' ?>">
            <i class="bi bi-calendar2-check<?= $current_page === 'checkin' ? '-fill' : '' ?>"></i><span>Check-in</span>
            <?php if ($header_checkin_pending): ?><span class="nav-badge" style="background:#f59e0b;color:#111;">!</span><?php endif; ?>
        </a>

        <a href="<?= $root_path ?>quest/" class="nav-link-item <?= $current_page === 'quest' ? 'active-nav' : '' ?>">
            <?= function_exists('getQlOriginalIconSvg') ? getQlOriginalIconSvg(22, $current_page === 'quest' ? 'nav-active' : 'nav') : '<i class="bi bi-award"></i>' ?><span>Daily Quest</span></a>

        <a href="#" class="nav-link-item js-ai-notif-trigger" onclick="event.preventDefault(); openAiMigrationNotif();">
            <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;" aria-hidden="true"><path d="M9.937 15.5A2 2 0 0 0 8.5 14.063l-6.135-1.582a.5.5 0 0 1 0-.962L8.5 9.936A2 2 0 0 0 9.937 8.5l1.582-6.135a.5.5 0 0 1 .963 0L14.063 8.5A2 2 0 0 0 15.5 9.937l6.135 1.581a.5.5 0 0 1 0 .964L15.5 14.063a2 2 0 0 0-1.437 1.437l-1.582 6.135a.5.5 0 0 1-.963 0z"/><path d="M20 3v4"/><path d="M22 5h-4"/><path d="M4 17v2"/><path d="M5 18H3"/></svg><span>Postquily AI</span></a>

        <a href="<?= $root_path ?>member/" class="nav-link-item <?= $current_page === 'member' ? 'active-nav' : '' ?>">
            <i class="bi bi-award<?= $current_page === 'member' ? '-fill' : '' ?>"></i><span>Member</span></a>

        <a href="<?= $root_path ?>support/" class="nav-link-item <?= $current_page === 'support' ? 'active-nav' : '' ?>">
            <i class="bi bi-life-preserver"></i><span>Support</span></a>

        <?php if (isset($_SESSION['user_id'])): ?>
        <a href="<?= $root_path ?>notifications/" class="nav-link-item <?= $current_page === 'notifications' ? 'active-nav' : '' ?>">
            <i class="bi bi-bell<?= $notif_count > 0 ? '-fill' : '' ?>"></i>
            <span>Notifications</span>
            <?php if ($notif_count > 0): ?><span class="nav-badge"><?= $notif_count > 9 ? '9+' : $notif_count ?></span><?php endif; ?>
        </a>

        <a href="<?= $root_path ?>dm/" class="nav-link-item <?= $current_page === 'dm' ? 'active-nav' : '' ?>">
            <i class="bi bi-envelope<?= $dm_count > 0 ? '-fill' : '' ?>"></i>
            <span>Messages</span>
            <?php if ($dm_count > 0): ?><span class="nav-badge"><?= $dm_count > 9 ? '9+' : $dm_count ?></span><?php endif; ?>
        </a>

        <a href="<?= $root_path ?>bookmarks/" class="nav-link-item <?= $current_page === 'bookmarks' ? 'active-nav' : '' ?>">
            <i class="bi bi-bookmark<?= $current_page === 'bookmarks' ? '-fill' : '' ?>"></i><span>Bookmarks</span></a>

        <a href="<?= $root_path ?>profile/<?= urlencode($_SESSION['username']) ?>" class="nav-link-item <?= $current_page === 'profile' ? 'active-nav' : '' ?>">
            <i class="bi bi-person-circle"></i><span>Profile</span></a>

        <?php if (isSuperAdmin()): ?>
        <a href="<?= $root_path ?>admin/" class="nav-link-item <?= $current_page === 'admin' ? 'active-nav' : '' ?>" style="color:#c00">
            <i class="bi bi-shield-fill-exclamation"></i><span>Admin</span></a>
        <?php endif; ?>

        <button class="btn btn-primary w-100 rounded-pill py-2 fw-bold mt-3 d-none d-lg-block shadow-sm" data-bs-toggle="modal" data-bs-target="#postModal">
            New Post</button>

        <?php else: ?>
        <a href="#" class="nav-link-item" data-bs-toggle="modal" data-bs-target="#authModal">
            <i class="bi bi-person-circle"></i><span>Profile</span></a>
        <button class="btn btn-primary w-100 rounded-pill py-2 fw-bold mt-3 mb-2 d-none d-lg-block shadow-sm" data-bs-toggle="modal" data-bs-target="#authModal">
            Join Now</button>
        <?php endif; ?>
    </div>

    <?php if (isset($_SESSION['user_id'])): ?>
    <div class="mb-4 dropdown">
        <div class="d-flex align-items-center gap-2 p-2" data-bs-toggle="dropdown" style="cursor:pointer;">
            <div class="modern-avatar" style="width:40px;height:40px;font-size:1rem;">
                <?= getAvatarHtml($_SESSION['username'], $_SESSION['avatar_url'] ?? '', 40) ?>
            </div>
            <div class="d-none d-lg-block">
                <div class="fw-bold d-inline-flex align-items-center gap-1 flex-wrap" style="font-size:.9rem;"><span>@<?= htmlspecialchars($_SESSION['username']) ?></span><?= getAdminCheckmarkHtml($_SESSION['role'] ?? 'user', 14, (int)($headerQlStatus['level'] ?? 1)) ?></div>
            </div>
        </div>
        <ul class="dropdown-menu border-0 shadow rounded-4">
            <li><a class="dropdown-item" href="<?= $root_path ?>profile/<?= urlencode($_SESSION['username']) ?>">View Profile</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><form method="POST"><?= csrfField() ?><button name="logout" class="dropdown-item text-danger">Logout</button></form></li>
        </ul>
    </div>
    <?php else: ?>
    <div class="mb-4 mt-2"><button class="btn btn-outline-dark w-100 rounded-pill" data-bs-toggle="modal" data-bs-target="#authModal">Login</button></div>
    <?php endif; ?>
</div>

<div class="feed-center<?= !empty($wide_layout) ? ' feed-center-wide' : '' ?>">
<div class="p-3 border-bottom sticky-top d-flex align-items-center justify-content-between gap-2" style="background:rgba(255,255,255,.98);z-index:100;">
    <h5 class="fw-bold mb-0 text-truncate"><?= htmlspecialchars($page_title) ?></h5>
    <button type="button" class="lk-ai-header-btn js-ai-notif-trigger" onclick="openAiMigrationNotif()" title="AI Postquily -> LamanKita" aria-label="Postquily AI">
        <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9.937 15.5A2 2 0 0 0 8.5 14.063l-6.135-1.582a.5.5 0 0 1 0-.962L8.5 9.936A2 2 0 0 0 9.937 8.5l1.582-6.135a.5.5 0 0 1 .963 0L14.063 8.5A2 2 0 0 0 15.5 9.937l6.135 1.581a.5.5 0 0 1 0 .964L15.5 14.063a2 2 0 0 0-1.437 1.437l-1.582 6.135a.5.5 0 0 1-.963 0z"/><path d="M20 3v4"/><path d="M22 5h-4"/><path d="M4 17v2"/><path d="M5 18H3"/></svg>
        <span>AI</span>
    </button>
</div>
