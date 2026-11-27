<?php
$root_path = '../'; $api_path = '../api/'; $home_url = '../index.php';
$current_page = 'profile'; $page_title = 'Profile';
require '../includes/config.php';
require '../includes/functions.php';
require '../includes/auth_handler.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SESSION['user_id'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token');
    }
    $meId = (int)$_SESSION['user_id'];
    $mePerks = function_exists('getUserTierPerks') ? getUserTierPerks($db, $meId) : [];

    // Unified profile save (plus backward compatibility if legacy submit keys are posted)
    if (isset($_POST['save_profile']) || isset($_POST['update_avatar']) || isset($_POST['update_banner']) || isset($_POST['update_bio'])) {
        // 0. Username
        if (isset($_POST['username'])) {
            $rawUsername = trim((string)$_POST['username']);
            $currentUsername = (string)($_SESSION['username'] ?? '');
            if ($rawUsername !== '' && $rawUsername !== $currentUsername) {
                if (strlen($rawUsername) < 3 || strlen($rawUsername) > 15) {
                    $_SESSION['profile_flash_err'] = 'Username harus antara 3 hingga 15 karakter.';
                } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $rawUsername)) {
                    $_SESSION['profile_flash_err'] = 'Username hanya boleh berisi huruf, angka, dan underscore (_).';
                } else {
                    $reservedRoutes = [
                        'admin', 'api', 'assets', 'avatar', 'berantai', 'bookmarks', 'chat', 'checkin',
                        'css', 'dm', 'explore', 'factions', 'includes', 'js', 'leaderboard', 'member',
                        'notifications', 'post', 'profile', 'quest', 'ram', 'router', 'scripts',
                        'search', 'settings', 'stickers', 'storage', 'superadmin_gate', 'support',
                        'tests', 'uploads', 'wa-bot'
                    ];
                    if (in_array(strtolower($rawUsername), $reservedRoutes, true)) {
                        $_SESSION['profile_flash_err'] = 'Username @"' . htmlspecialchars($rawUsername) . '" tidak dapat digunakan (nama sistem).';
                    } else {
                        $chk = $db->prepare('SELECT id FROM users WHERE LOWER(username) = LOWER(:u) AND id != :my_id LIMIT 1');
                        $chk->bindValue(':u', $rawUsername, SQLITE3_TEXT);
                        $chk->bindValue(':my_id', $meId, SQLITE3_INTEGER);
                        $chkRes = $chk->execute();
                        if ($chkRes && $chkRes->fetchArray(SQLITE3_NUM)) {
                            $_SESSION['profile_flash_err'] = 'Username @' . htmlspecialchars($rawUsername) . ' sudah digunakan oleh pengguna lain.';
                        } else {
                            $upU = $db->prepare('UPDATE users SET username = :u WHERE id = :id');
                            $upU->bindValue(':u', $rawUsername, SQLITE3_TEXT);
                            $upU->bindValue(':id', $meId, SQLITE3_INTEGER);
                            $upU->execute();
                            $_SESSION['username'] = $rawUsername;
                        }
                    }
                }
            }
        }

        // 1. Bio
        if (isset($_POST['bio'])) {
            $rawBio = trim((string)$_POST['bio']);
            $bio = function_exists('mb_substr') ? mb_substr($rawBio, 0, 300, 'UTF-8') : substr($rawBio, 0, 300);
            $stmt = $db->prepare('UPDATE users SET bio=:b WHERE id=:id');
            $stmt->bindValue(':b', $bio);
            $stmt->bindValue(':id', $meId, SQLITE3_INTEGER);
            $stmt->execute();
        }

        // 2. Avatar (GIF requires allow_avatar_gif, legacy premium, or admin/superadmin staff)
        if (!empty($_FILES['avatar_file']['name'])) {
            $isStaff = (function_exists('isAdmin') && isAdmin()) || in_array($_SESSION['role'] ?? '', ['admin', 'superadmin'], true);
            $allowAvatarGif = !empty($mePerks['allow_avatar_gif']) || isPremiumUser($db, $meId) || $isStaff;
            $maxAvatarSize = $isStaff ? (25 * 1024 * 1024) : MAX_UPLOAD_SIZE;
            $uploadResult = handleImageUpload($_FILES['avatar_file'], $allowAvatarGif, $maxAvatarSize);
            if ($uploadResult['success']) {
                $stmt = $db->prepare('UPDATE users SET avatar_url=:a WHERE id=:id');
                $stmt->bindValue(':a', $uploadResult['path']);
                $stmt->bindValue(':id', $meId, SQLITE3_INTEGER);
                $stmt->execute();
                $_SESSION['avatar_url'] = $uploadResult['path'];
            } else {
                $_SESSION['profile_flash_err'] = $uploadResult['error'] ?? 'Gagal mengunggah avatar.';
            }
        } elseif (!empty($_POST['clear_avatar'])) {
            $stmt = $db->prepare("UPDATE users SET avatar_url='' WHERE id=:id");
            $stmt->bindValue(':id', $meId, SQLITE3_INTEGER);
            $stmt->execute();
            $_SESSION['avatar_url'] = '';
        } elseif (isset($_POST['avatar_url'])) {
            $url = trim((string)$_POST['avatar_url']);
            if ($url !== '') {
                if (!preg_match('~^https?://~i', $url) && !str_starts_with($url, '//') && !str_starts_with($url, '/')) {
                    $url = 'https://' . $url;
                }
                if (filter_var($url, FILTER_VALIDATE_URL)) {
                    $stmt = $db->prepare('UPDATE users SET avatar_url=:a WHERE id=:id');
                    $stmt->bindValue(':a', $url);
                    $stmt->bindValue(':id', $meId, SQLITE3_INTEGER);
                    $stmt->execute();
                    $_SESSION['avatar_url'] = $url;
                }
            }
        }

        // 3. Banner (FREE for all tiers including GIF support, with elevated size limit for admin/superadmin)
        if (!empty($_FILES['banner_file']['name'])) {
            $isStaff = (function_exists('isAdmin') && isAdmin()) || in_array($_SESSION['role'] ?? '', ['admin', 'superadmin'], true);
            $maxBannerSize = ($isStaff || !empty($mePerks['allow_banner_gif'])) ? (30 * 1024 * 1024) : (15 * 1024 * 1024);
            $uploadResult = handleImageUpload($_FILES['banner_file'], true, $maxBannerSize);
            if ($uploadResult['success']) {
                $stmt = $db->prepare('UPDATE users SET banner_url=:b WHERE id=:id');
                $stmt->bindValue(':b', $uploadResult['path']);
                $stmt->bindValue(':id', $meId, SQLITE3_INTEGER);
                $stmt->execute();
            } else {
                $_SESSION['profile_flash_err'] = $uploadResult['error'] ?? 'Gagal mengunggah banner.';
            }
        } elseif (!empty($_POST['clear_banner'])) {
            $stmt = $db->prepare("UPDATE users SET banner_url='' WHERE id=:id");
            $stmt->bindValue(':id', $meId, SQLITE3_INTEGER);
            $stmt->execute();
        } elseif (isset($_POST['banner_url'])) {
            $url = trim((string)$_POST['banner_url']);
            if ($url !== '') {
                if (!preg_match('~^https?://~i', $url) && !str_starts_with($url, '//') && !str_starts_with($url, '/')) {
                    $url = 'https://' . $url;
                }
                if (filter_var($url, FILTER_VALIDATE_URL)) {
                    $stmt = $db->prepare('UPDATE users SET banner_url=:b WHERE id=:id');
                    $stmt->bindValue(':b', $url);
                    $stmt->bindValue(':id', $meId, SQLITE3_INTEGER);
                    $stmt->execute();
                }
            }
        }

        // 4. Profile Accent Color (Basic+)
        if (!empty($mePerks['allow_accent_color']) && array_key_exists('profile_accent', $_POST)) {
            $accent = !empty($_POST['reset_accent']) ? '' : (function_exists('normalizeHexColor') ? normalizeHexColor((string)$_POST['profile_accent']) : '');
            $stmt = $db->prepare('UPDATE users SET profile_accent=:ac WHERE id=:id');
            $stmt->bindValue(':ac', $accent);
            $stmt->bindValue(':id', $meId, SQLITE3_INTEGER);
            $stmt->execute();
        }

        // 5. Mood Status Pill (Super)
        if (!empty($mePerks['allow_mood_pill']) && array_key_exists('mood_text', $_POST)) {
            $rawMood = trim((string)$_POST['mood_text']);
            $mood = function_exists('mb_substr') ? mb_substr($rawMood, 0, 60, 'UTF-8') : substr($rawMood, 0, 60);
            $stmt = $db->prepare('UPDATE users SET mood_text=:m WHERE id=:id');
            $stmt->bindValue(':m', $mood);
            $stmt->bindValue(':id', $meId, SQLITE3_INTEGER);
            $stmt->execute();
        }

        // 6. Hidden Badges toggle (Medium+)
        if (!empty($mePerks['allow_badge_toggle']) && isset($_POST['badge_toggle_submitted'])) {
            $hiddenArr = array_values(array_unique(array_filter(array_map(static function ($k) {
                return preg_replace('/[^a-z0-9_]/i', '', (string)$k);
            }, (array)($_POST['hidden_badges'] ?? [])))));
            $stmt = $db->prepare('UPDATE users SET hidden_badges=:hb WHERE id=:id');
            $stmt->bindValue(':hb', json_encode($hiddenArr));
            $stmt->bindValue(':id', $meId, SQLITE3_INTEGER);
            $stmt->execute();
        }

        if (empty($_SESSION['profile_flash_err'])) {
            $_SESSION['profile_flash_ok'] = 'Profil berhasil disimpan.';
        }
        header('Location: ' . urlencode($_SESSION['username']));
        exit;
    }

    // Create Highlight (Sorotan)
    if (isset($_POST['create_highlight'])) {
        $hlTitle = trim((string)($_POST['highlight_title'] ?? ''));
        if ($hlTitle === '') {
            $hlTitle = 'Sorotan';
        } else {
            $hlTitle = function_exists('mb_substr') ? mb_substr($hlTitle, 0, 20, 'UTF-8') : substr($hlTitle, 0, 20);
        }

        if (!empty($_FILES['highlight_image']['name'])) {
            $allowGif = !empty($mePerks['allow_avatar_gif']) || isPremiumUser($db, $meId);
            $uploadResult = handleImageUpload($_FILES['highlight_image'], $allowGif);
            if ($uploadResult['success']) {
                if (function_exists('ensureHighlightsTableExists')) {
                    ensureHighlightsTableExists($db);
                }
                $stmt = $db->prepare('INSERT INTO highlights (user_id, title, image_url) VALUES (:uid, :title, :img)');
                $stmt->bindValue(':uid', $meId, SQLITE3_INTEGER);
                $stmt->bindValue(':title', $hlTitle, SQLITE3_TEXT);
                $stmt->bindValue(':img', $uploadResult['path'], SQLITE3_TEXT);
                $stmt->execute();
                $_SESSION['profile_flash_ok'] = 'Sorotan berhasil ditambahkan.';
            } else {
                $_SESSION['profile_flash_err'] = $uploadResult['error'] ?? 'Gagal mengunggah gambar sorotan.';
            }
        } else {
            $_SESSION['profile_flash_err'] = 'Harap pilih gambar untuk sorotan.';
        }
        header('Location: ' . urlencode($_SESSION['username']));
        exit;
    }

    // Delete Highlight (Sorotan)
    if (isset($_POST['delete_highlight_id'])) {
        $delId = (int)$_POST['delete_highlight_id'];
        if ($delId > 0) {
            if (function_exists('ensureHighlightsTableExists')) {
                ensureHighlightsTableExists($db);
            }
            $stmt = $db->prepare('DELETE FROM highlights WHERE id = :id AND user_id = :uid');
            $stmt->bindValue(':id', $delId, SQLITE3_INTEGER);
            $stmt->bindValue(':uid', $meId, SQLITE3_INTEGER);
            $stmt->execute();
            $_SESSION['profile_flash_ok'] = 'Sorotan berhasil dihapus.';
        }
        header('Location: ' . urlencode($_SESSION['username']));
        exit;
    }
}

$flashOk = $_SESSION['profile_flash_ok'] ?? '';
$flashErr = $_SESSION['profile_flash_err'] ?? '';
unset($_SESSION['profile_flash_ok'], $_SESSION['profile_flash_err']);

$view_profile = null;
if (isset($_GET['u'])) {
    $stmt = $db->prepare('SELECT * FROM users WHERE username=:u');
    $stmt->bindValue(':u', $_GET['u']);
    $view_profile = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
}
if (!$view_profile) { header('Location: ../index.php'); exit; }

$is_silo = in_array($view_profile['username'], ['silo','rizal']);
$is_me   = isset($_SESSION['user_id']) && $_SESSION['user_id'] == $view_profile['id'];
$is_superadmin = $view_profile['role'] === 'superadmin';
$show_username = true; // Always show username
$is_premium = isset($view_profile['is_premium']) && $view_profile['is_premium'] == 1;
$profilePerks = function_exists('getUserTierPerks') ? getUserTierPerks($db, (int)$view_profile['id']) : [];
$profileAccent = (!empty($profilePerks['allow_accent_color']) && !empty($view_profile['profile_accent']) && function_exists('normalizeHexColor'))
    ? normalizeHexColor((string)$view_profile['profile_accent'])
    : '';
$hiddenBadges = [];
if (!empty($profilePerks['allow_badge_toggle']) && !empty($view_profile['hidden_badges'])) {
    $decHb = json_decode((string)$view_profile['hidden_badges'], true);
    if (is_array($decHb)) $hiddenBadges = $decHb;
}

if (function_exists('publishDueScheduledPosts')) {
    publishDueScheduledPosts($db);
}
if (function_exists('recordProfileVisit')) {
    recordProfileVisit($db, (int)$view_profile['id'], (int)($_SESSION['user_id'] ?? 0));
}

$highlights = function_exists('getUserHighlights') ? getUserHighlights($db, (int)$view_profile['id'], $root_path) : [];

$is_following = false;
if (isset($_SESSION['user_id']) && !$is_me) {
    $fStmt = $db->prepare('SELECT COUNT(*) FROM follows WHERE follower_id=:me AND following_id=:target');
    $fStmt->bindValue(':me', (int)$_SESSION['user_id'], SQLITE3_INTEGER);
    $fStmt->bindValue(':target', (int)$view_profile['id'], SQLITE3_INTEGER);
    $is_following = ((int)$fStmt->execute()->fetchArray(SQLITE3_NUM)[0]) > 0;
}
$cFersStmt = $db->prepare('SELECT COUNT(*) FROM follows WHERE following_id=:id');
$cFersStmt->bindValue(':id', (int)$view_profile['id'], SQLITE3_INTEGER);
$f_ers = (int)$cFersStmt->execute()->fetchArray(SQLITE3_NUM)[0];

$cFingStmt = $db->prepare('SELECT COUNT(*) FROM follows WHERE follower_id=:id');
$cFingStmt->bindValue(':id', (int)$view_profile['id'], SQLITE3_INTEGER);
$f_ing = (int)$cFingStmt->execute()->fetchArray(SQLITE3_NUM)[0];

$cPostStmt = $db->prepare("SELECT COUNT(*) FROM posts WHERE user_id=:id AND COALESCE(status, 'published')='published' AND thread_parent_id IS NULL");
$cPostStmt->bindValue(':id', (int)$view_profile['id'], SQLITE3_INTEGER);
$post_count = (int)$cPostStmt->execute()->fetchArray(SQLITE3_NUM)[0];

$siteUrl = function_exists('getSiteUrl') ? getSiteUrl() : 'https://postquily.com';
$canonical_url = $siteUrl . '/profile/' . rawurlencode((string)$view_profile['username']);
$cleanBio = trim(strip_tags((string)($view_profile['bio'] ?? '')));
$page_title = '@' . $view_profile['username'];
if ($cleanBio !== '') {
    $meta_description = '@' . $view_profile['username'] . ' di Postquily: ' . (function_exists('mb_strimwidth') ? mb_strimwidth($cleanBio, 0, 140, '...') : substr($cleanBio, 0, 140));
} else {
    $meta_description = 'Lihat profil, postingan, dan aktivitas terbaru @' . $view_profile['username'] . ' di platform media sosial Postquily.';
}
$meta_author = '@' . $view_profile['username'];
$og_type = 'profile';

if (!empty($view_profile['avatar_url'])) {
    $rawAv = (string)$view_profile['avatar_url'];
    $og_image = preg_match('~^https?://~i', $rawAv) ? $rawAv : ($siteUrl . '/' . ltrim($rawAv, '/'));
} elseif (!empty($view_profile['banner_url'])) {
    $rawBn = (string)$view_profile['banner_url'];
    $og_image = preg_match('~^https?://~i', $rawBn) ? $rawBn : ($siteUrl . '/' . ltrim($rawBn, '/'));
}

$json_ld = [
    '@context' => 'https://schema.org',
    '@type' => 'ProfilePage',
    'mainEntity' => [
        '@type' => 'Person',
        'name' => (string)$view_profile['username'],
        'alternateName' => '@' . (string)$view_profile['username'],
        'description' => $cleanBio !== '' ? $cleanBio : ('Profil @' . $view_profile['username'] . ' di Postquily'),
        'url' => $canonical_url,
        'interactionStatistic' => [
            [
                '@type' => 'InteractionCounter',
                'interactionType' => 'https://schema.org/WriteAction',
                'userInteractionCount' => (int)$post_count,
            ],
            [
                '@type' => 'InteractionCounter',
                'interactionType' => 'https://schema.org/FollowAction',
                'userInteractionCount' => (int)$f_ers,
            ],
        ],
    ],
];
if (!empty($og_image)) {
    $json_ld['mainEntity']['image'] = $og_image;
}

require '../includes/header.php';
?>

<?php if (!empty($flashOk)): ?>
<div class="alert alert-success rounded-4 py-2 px-3 m-3 small fw-bold"><?= htmlspecialchars($flashOk) ?></div>
<?php endif; ?>
<?php if (!empty($flashErr)): ?>
<div class="alert alert-danger rounded-4 py-2 px-3 m-3 small fw-bold"><?= htmlspecialchars($flashErr) ?></div>
<?php endif; ?>

<style>
.profile-details h4 .ql-inline-badge,
.profile-header h4 .ql-inline-badge {
    background: #F8F9FA !important;
    color: #000000 !important;
    -webkit-text-fill-color: #000000 !important;
    border: 1px solid #dee2e6 !important;
    box-shadow: none !important;
}
.profile-sorotan-container{padding:4px 0 10px;margin-bottom:12px;border-bottom:1px solid #f1f5f9}
.sorotan-scroll-track{display:flex;gap:14px;overflow-x:auto;padding:4px 2px;scrollbar-width:none;-ms-overflow-style:none}
.sorotan-scroll-track::-webkit-scrollbar{display:none}
.sorotan-item{flex:0 0 auto;display:flex;flex-direction:column;align-items:center;gap:5px;width:66px;text-align:center;cursor:pointer;user-select:none;text-decoration:none}
.sorotan-cube{width:64px;height:64px;border-radius:18px;border:2px solid #0f172a;padding:2.5px;background:#ffffff;display:flex;align-items:center;justify-content:center;transition:transform .18s ease,border-color .18s ease,box-shadow .18s ease;box-shadow:0 2px 6px rgba(15,23,42,.06)}
.sorotan-item:hover .sorotan-cube{transform:translateY(-2px);border-color:#7c3aed;box-shadow:0 4px 12px rgba(124,58,237,.2)}
.sorotan-cube-inner{width:100%;height:100%;border-radius:14px;overflow:hidden;background:#f1f5f9}
.sorotan-cube-inner img{width:100%;height:100%;object-fit:cover;display:block}
.sorotan-add-cube{border:2px dashed #94a3b8;background:#f8fafc;color:#475569;font-size:1.35rem;border-radius:18px}
.sorotan-item:hover .sorotan-add-cube{border-color:#7c3aed;background:#f5f3ff;color:#7c3aed}
.sorotan-label{font-size:.72rem;font-weight:600;color:#1e293b;width:100%;max-width:64px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;line-height:1.2}
</style>

<div class="profile-header" <?= $profileAccent !== '' ? 'style="border-bottom:3px solid ' . htmlspecialchars($profileAccent, ENT_QUOTES, 'UTF-8') . ';"' : '' ?>>
    <div class="profile-banner" <?= $profileAccent !== '' ? 'style="background:linear-gradient(135deg,' . htmlspecialchars($profileAccent, ENT_QUOTES, 'UTF-8') . ' 0%,#1e293b 100%);"' : '' ?>>
        <?php
        $rawBanner = $view_profile['banner_url'] ?? '';
        $bannerSrc = $rawBanner;
        if (!empty($bannerSrc) && !preg_match('~^https?://|^//|^/~', $bannerSrc)) {
            $bannerSrc = $root_path . ltrim($bannerSrc, '/');
        }
        if (!empty($bannerSrc)):
        ?>
        <img src="<?= htmlspecialchars($bannerSrc) ?>" style="width:100%;height:100%;object-fit:cover;position:absolute;top:0;left:0;" alt="Banner">
        <?php endif; ?>
        <?php if ($is_me): ?>
        <button class="btn btn-dark rounded-circle position-absolute settings-gear-btn" data-bs-toggle="modal" data-bs-target="#settingsModal">
            <i class="bi bi-gear-fill"></i>
        </button>
        <style>
        .settings-gear-btn {
            top: 15px;
            right: 15px;
            width: 40px;
            height: 40px;
            z-index: 100;
        }
        @media (max-width: 576px) {
            .settings-gear-btn {
                top: 10px;
                right: 10px;
                width: 36px;
                height: 36px;
            }
            .settings-gear-btn i {
                font-size: 0.9rem;
            }
        }
        @media (min-width: 1200px) {
            .settings-gear-btn {
                top: 20px;
                right: 20px;
                width: 44px;
                height: 44px;
            }
        }
        </style>
        <?php endif; ?>
    </div>
    <div class="profile-avatar-wrapper">
        <div class="profile-avatar-main">
            <?php
            $rawAvatar = $view_profile['avatar_url'] ?? '';
            $avatarSrc = $rawAvatar;
            if (!empty($avatarSrc) && !preg_match('~^https?://|^//|^/~', $avatarSrc)) {
                $avatarSrc = $root_path . ltrim($avatarSrc, '/');
            }
            ?>
            <?php if (!empty($view_profile['avatar_url'])): ?>
                <img src="<?= htmlspecialchars($avatarSrc) ?>" style="width:110px;height:110px;border-radius:50%;object-fit:cover;border:4px solid #fff;">
            <?php else: ?>
                <?= strtoupper(substr($view_profile['username'], 0, 1)) ?>
            <?php endif; ?>
        </div>
        <div class="profile-action-buttons">
            <?php if (!$is_me && isset($_SESSION['user_id'])): ?>
                <button onclick="toggleFollow(<?= $view_profile['id'] ?>)" id="follow-btn" class="btn-follow <?= $is_following ? 'following' : 'unfollow' ?>">
                    <i class="bi bi-<?= $is_following ? 'check' : 'person-plus' ?>"></i>
                    <?= $is_following ? 'Following' : 'Follow' ?></button>
                <a href="../dm/?with=<?= urlencode($view_profile['username']) ?>" class="btn-action-primary"><i class="bi bi-envelope"></i> DM</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="profile-details">
        <?php if (!empty($highlights) || $is_me): ?>
        <div class="profile-sorotan-container">
            <div class="sorotan-scroll-track">
                <?php if ($is_me): ?>
                <div class="sorotan-item" onclick="new bootstrap.Modal(document.getElementById('addHighlightModal')).show()" role="button" title="Tambah Sorotan">
                    <div class="sorotan-cube sorotan-add-cube">
                        <i class="bi bi-plus-lg"></i>
                    </div>
                    <span class="sorotan-label">Baru</span>
                </div>
                <?php endif; ?>
                <?php foreach ($highlights as $hl): ?>
                <div class="sorotan-item" onclick="openHighlight('<?= htmlspecialchars($hl['display_image_url'], ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars($hl['title'], ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars($view_profile['username'], ENT_QUOTES, 'UTF-8') ?>', <?= (int)$hl['id'] ?>)" role="button" title="<?= htmlspecialchars($hl['title']) ?>">
                    <div class="sorotan-cube">
                        <div class="sorotan-cube-inner">
                            <img src="<?= htmlspecialchars($hl['display_image_url']) ?>" alt="<?= htmlspecialchars($hl['title']) ?>" loading="lazy">
                        </div>
                    </div>
                    <span class="sorotan-label"><?= htmlspecialchars($hl['title']) ?></span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <div class="d-flex align-items-center gap-2 flex-wrap">
            <h4 class="fw-bold mb-0 d-inline-flex align-items-center gap-1 flex-wrap"><span>@<?= htmlspecialchars($view_profile['username']) ?></span><?= getAdminCheckmarkHtml($view_profile['role'] ?? 'user', 20, (int)($view_profile['ql_level'] ?? 1)) ?></h4>
            <?php if (!empty($profilePerks['allow_mood_pill']) && !empty($view_profile['mood_text'])): ?>
                <span class="badge rounded-pill px-2 py-1" style="font-size:.73rem;background:#fef3c7;color:#92400e;border:1px solid #fde68a;font-weight:700;"><?= htmlspecialchars($view_profile['mood_text']) ?></span>
            <?php endif; ?>
            <?php if (!$view_profile['is_active']): ?>
                <span class="badge bg-danger border-0 px-2 py-1" style="font-size:.72rem;">Suspended</span>
            <?php endif; ?>
        </div>
        <p class="text-muted mb-2 small"><?= htmlspecialchars($view_profile['role']) ?> · Joined <?= !empty($view_profile['created_at']) ? date('d M Y', strtotime((string)$view_profile['created_at'])) : '-' ?></p>
        <?php
        $badgeLang = getEffectiveLanguage($db);
        $badgeRoleType = getRoleIconType(!empty($view_profile['role']) && $view_profile['role'] !== 'user' ? $view_profile['role'] : ($view_profile['membership_tier'] ?? ''));
        $is_dev_user = in_array(strtolower((string)($view_profile['username'] ?? '')), ['silo', 'rizal'], true);
        $badgeDescMap = [
            'early' => [
                'id' => 'Kamu bergabung dengan Postquily pada masa awal peluncuran. Terima kasih telah menjadi salah satu anggota pertama!',
                'en' => 'You joined Postquily during its early launch phase. Thank you for being one of the first members!'
            ],
            'verified' => [
                'id' => 'Akun ini telah terverifikasi oleh tim Postquily. Lencana ini menandakan keaslian dan kepercayaan akun.',
                'en' => 'This account has been verified by the Postquily team. This badge indicates authenticity and trust.'
            ],
            'developer' => [
                'id' => 'Akun ini adalah Developer resmi platform Postquily. Berperan aktif dalam pengembangan dan pemeliharaan sistem.',
                'en' => 'This account is an official Developer of the Postquily platform. Actively builds and maintains the system.'
            ],
            'admin' => [
                'id' => 'Akun ini adalah Admin / Super Admin resmi Postquily (Centang Ungu) dengan hak penuh setara Super.',
                'en' => 'This account is an official Postquily Admin / Super Admin (Purple Checkmark) with full Super-level perks.'
            ],
            'moderator' => [
                'id' => 'Akun ini memiliki role Moderator / Membership Super Postquily (Centang Kuning). Mencakup semua manfaat Free, Basic, dan Medium ditambah 5.000 karakter, Utas/Edit/Draft Unlimited, Jadwal Post, Pin 10 post, Avatar GIF, Status Mood, Analytics 30 hari + CTR, serta bonus +105% QLE.',
                'en' => 'This account holds the Postquily Moderator role / Super Membership (Yellow Checkmark). Includes all Free, Basic, and Medium perks plus 5,000 chars, unlimited threads/edits/drafts, post scheduling, 10 pinned posts, GIF avatars, mood pills, 30-day analytics + CTR, and +105% QLE.'
            ],
            'medium' => [
                'id' => 'Akun ini tergabung dalam Membership Postquily Medium. Mencakup semua manfaat Free dan Basic ditambah 2.500 karakter, edit 24 jam, 5 Draft, Pin 5 post, 4 gambar/post, Analytics 7 hari, DM Mutual, dan total bonus +45% QLE.',
                'en' => 'This account is subscribed to Postquily Medium Membership. Includes all Free and Basic perks plus 2,500 chars, 24h edit window, 5 drafts, 5 pinned posts, 4 images/post, 7-day analytics, mutual-only DM privacy, and +45% total QLE.'
            ],
            'basic' => [
                'id' => 'Akun ini tergabung dalam Membership Postquily Basic. Mencakup semua manfaat Free ditambah tanpa iklan, 1.000 karakter, edit 10 menit, Pin 3 post, 2 gambar/post, warna aksen profil, 2 Folder Bookmark, dan bonus +10% QLE.',
                'en' => 'This account is subscribed to Postquily Basic Membership. Includes all Free perks plus ad-free feed, 1,000 chars, 10-minute edit window, 3 pinned posts, 2 images/post, profile accent color, 2 bookmark folders, and +10% QLE.'
            ],
            'active' => [
                'id' => 'Kamu sudah membuat 10 postingan atau lebih. Terus bagikan pikiran dan ceritamu ke komunitas!',
                'en' => 'You have posted 10 or more posts. Keep sharing your thoughts with the community!'
            ],
            'popular' => [
                'id' => 'Kamu memiliki 10 pengikut atau lebih. Kontenmu diapresiasi oleh komunitas Postquily!',
                'en' => 'You have 10 or more followers. Your content is appreciated by the community!'
            ],
            'prototype' => [
                'id' => 'Akun ini adalah user prototype dari admin untuk testing suatu use case.',
                'en' => 'This account is a prototype user created by an admin for testing a use case.'
            ],
        ];
        $profileBadges = [
            [
                'key' => 'early',
                'label' => 'Early User',
                'owned' => true,
                'type' => 'icon',
                'bi' => 'bi-award-fill text-warning',
                'img' => 'https://cdn-icons-png.flaticon.com/512/2583/2583344.png',
                'color' => '#1f2937',
                'bg' => '#f8f9fa',
                'border' => '1px solid #dee2e6',
                'desc' => $badgeDescMap['early'][$badgeLang]
            ],
            [
                'key' => 'verified',
                'label' => 'Verified',
                'owned' => true,
                'type' => 'icon',
                'bi' => 'bi-patch-check-fill text-primary',
                'img' => 'https://cdn-icons-png.flaticon.com/512/6270/6270515.png',
                'color' => '#1f2937',
                'bg' => '#f8f9fa',
                'border' => '1px solid #dee2e6',
                'desc' => $badgeDescMap['verified'][$badgeLang]
            ],
            [
                'key' => 'developer',
                'label' => 'Developer',
                'owned' => $is_dev_user,
                'type' => 'svg',
                'svgSizeTab' => 56,
                'color' => '#14532d',
                'bg' => '#dcfce7',
                'border' => '1px solid #86efac',
                'desc' => $badgeDescMap['developer'][$badgeLang]
            ],
            [
                'key' => 'admin',
                'label' => 'Admin',
                'owned' => ($badgeRoleType === 'admin'),
                'type' => 'svg',
                'svgSizeTab' => 56,
                'color' => '#1f2937',
                'bg' => '#f8f9fa',
                'border' => '1px solid #dee2e6',
                'desc' => $badgeDescMap['admin'][$badgeLang]
            ],
            [
                'key' => 'moderator',
                'label' => 'Moderator',
                'owned' => ($badgeRoleType === 'moderator'),
                'type' => 'svg',
                'svgSizeTab' => 56,
                'color' => '#1f2937',
                'bg' => '#f8f9fa',
                'border' => '1px solid #dee2e6',
                'desc' => $badgeDescMap['moderator'][$badgeLang]
            ],
            [
                'key' => 'medium',
                'label' => 'Medium',
                'owned' => ($badgeRoleType === 'medium'),
                'type' => 'svg',
                'svgSizeTab' => 52,
                'color' => '#1f2937',
                'bg' => '#f8f9fa',
                'border' => '1px solid #dee2e6',
                'desc' => $badgeDescMap['medium'][$badgeLang]
            ],
            [
                'key' => 'basic',
                'label' => 'Basic',
                'owned' => ($badgeRoleType === 'basic'),
                'type' => 'svg',
                'svgSizeTab' => 54,
                'color' => '#1f2937',
                'bg' => '#f8f9fa',
                'border' => '1px solid #dee2e6',
                'desc' => $badgeDescMap['basic'][$badgeLang]
            ],
            [
                'key' => 'active',
                'label' => 'Active Poster',
                'owned' => ($post_count >= 10),
                'type' => 'icon',
                'bi' => 'bi-fire text-danger',
                'img' => 'https://cdn-icons-png.flaticon.com/512/3176/3176366.png',
                'color' => '#1f2937',
                'bg' => '#f8f9fa',
                'border' => '1px solid #dee2e6',
                'desc' => $badgeDescMap['active'][$badgeLang]
            ],
            [
                'key' => 'popular',
                'label' => 'Popular',
                'owned' => ($f_ers >= 10),
                'type' => 'icon',
                'bi' => 'bi-people-fill text-success',
                'img' => 'https://cdn-icons-png.flaticon.com/512/1380/1380338.png',
                'color' => '#1f2937',
                'bg' => '#f8f9fa',
                'border' => '1px solid #dee2e6',
                'desc' => $badgeDescMap['popular'][$badgeLang]
            ],
        ];
        if (!empty($view_profile['is_prototype'])) {
            array_splice($profileBadges, 2, 0, [[
                'key' => 'prototype',
                'label' => 'Prototype User',
                'owned' => true,
                'type' => 'svg',
                'svgSizeTab' => 56,
                'color' => '#1d4ed8',
                'bg' => '#eff6ff',
                'border' => '1px solid #bfdbfe',
                'desc' => $badgeDescMap['prototype'][$badgeLang]
            ]]);
        }
        ?>
        <div class="d-flex flex-wrap gap-2 mb-2 align-items-center" id="profileBadgesStrip">
            <?php foreach ($profileBadges as $pb):
                if (empty($pb['owned'])) continue;
                if (!empty($hiddenBadges) && in_array($pb['key'], $hiddenBadges, true)) continue;
            ?>
            <button type="button" class="badge rounded-pill px-2 py-1 d-inline-flex align-items-center gap-1" style="background:<?= $pb['bg'] ?>;color:<?= $pb['color'] ?>;border:<?= $pb['border'] ?>;font-size:.74rem;font-weight:700;cursor:pointer;" onclick="showBadgeInfo('<?= htmlspecialchars($pb['key'], ENT_QUOTES, 'UTF-8') ?>','<?= htmlspecialchars($pb['label'], ENT_QUOTES, 'UTF-8') ?>','<?= htmlspecialchars($pb['desc'], ENT_QUOTES, 'UTF-8') ?>',true)">
                <span class="d-inline-flex align-items-center">
                    <?php if ($pb['type'] === 'svg'): ?>
                        <?= getRoleBadgeSvg($pb['key'], 14) ?>
                    <?php else: ?>
                        <i class="bi <?= htmlspecialchars($pb['bi'], ENT_QUOTES, 'UTF-8') ?>"></i>
                    <?php endif; ?>
                </span>
                <span><?= htmlspecialchars($pb['label']) ?></span>
            </button>
            <?php endforeach; ?>
        </div>
        <?php
        $profileQl = function_exists('getUserQlStatus') ? getUserQlStatus($db, (int)$view_profile['id']) : ['level' => 1, 'current_qle' => 0, 'next_level_qle' => 1000, 'progress_pct' => 0, 'total_qle' => 0];
        ?>
        <div class="rounded-4 p-2 px-3 mb-2 border d-flex flex-column gap-1" style="background:#f8fafc;">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-1">
                <div class="d-flex align-items-center gap-2">
                    <?= getQlBadgeHtml((int)$profileQl['level']) ?>
                    <span class="fw-bold" style="font-size:.78rem;color:#0f172a;"><?= number_format((int)$profileQl['total_qle']) ?> QLE</span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="text-muted" style="font-size:.73rem;"><?= number_format((int)$profileQl['current_qle']) ?> / <?= number_format((int)$profileQl['next_level_qle']) ?> ke QL <?= (int)$profileQl['level'] + 1 ?></span>
                </div>
            </div>
            <div class="progress" style="height:6px;border-radius:999px;background:#e2e8f0;">
                <div class="progress-bar" role="progressbar" style="width:<?= (float)$profileQl['progress_pct'] ?>%;background:linear-gradient(90deg,#f59e0b,#eab308);border-radius:999px;"></div>
            </div>
        </div>
        <p class="mb-3"><?= nl2br(htmlspecialchars($view_profile['bio'] ?: 'No bio yet.')) ?></p>

        <?php if ($is_me): ?>
        <div class="d-flex gap-2 mb-3 flex-wrap align-items-center">
            <button class="btn btn-outline-dark btn-sm rounded-pill" data-bs-toggle="collapse" data-bs-target="#editProfilePanel">
                <i class="bi bi-pencil"></i> Edit Profile</button>
            <span class="small text-muted">Pin limit: <b><?= (int)($profilePerks['pin_post_limit'] ?? 1) ?></b> post</span>
        </div>
        <div class="collapse mb-3" id="editProfilePanel">
            <div class="card border rounded-4 p-3">
                <form method="POST" enctype="multipart/form-data">
                    <?= csrfField() ?>
                    <div class="mb-3">
                        <label class="form-label fw-bold small">Username</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light text-muted fw-bold">@</span>
                            <input type="text" name="username" class="form-control form-control-sm" value="<?= htmlspecialchars($view_profile['username'] ?? '', ENT_QUOTES, 'UTF-8') ?>" maxlength="15" pattern="[a-zA-Z0-9_]+" placeholder="username_kamu" required>
                        </div>
                        <div class="form-text" style="font-size:.72rem;">Maksimal 15 karakter. Hanya boleh huruf, angka, dan underscore (_).</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small">Bio</label>
                        <textarea name="bio" class="form-control form-control-sm" rows="3" maxlength="300" placeholder="Ceritain tentang diri kamu..."><?= htmlspecialchars($view_profile['bio'] ?? '') ?></textarea>
                    </div>

                    <div class="mb-3 p-2 rounded-3 bg-light border">
                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                            <div>
                                <span class="fw-bold small d-block"><i class="bi bi-stars text-warning me-1"></i>Sorotan Profil</span>
                                <span class="text-muted" style="font-size:.73rem;">Kelola sorotan story (rounded cube) di profil Anda.</span>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" onclick="new bootstrap.Modal(document.getElementById('addHighlightModal')).show()">
                                <i class="bi bi-plus-lg me-1"></i>Tambah
                            </button>
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold small">Avatar <?= !empty($profilePerks['allow_avatar_gif']) ? '<span class="badge bg-warning text-dark ms-1">GIF OK</span>' : '' ?></label>
                            <input type="file" name="avatar_file" class="form-control form-control-sm mb-1" accept="<?= !empty($profilePerks['allow_avatar_gif']) ? 'image/jpeg,image/png,image/gif,image/webp' : 'image/jpeg,image/png,image/webp' ?>">
                            <input type="url" name="avatar_url" class="form-control form-control-sm" placeholder="Or Avatar URL (https://...)" value="<?= htmlspecialchars($view_profile['avatar_url'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold small">Banner Profil <span class="badge bg-warning text-dark ms-1">GIF OK</span></label>
                            <input type="file" name="banner_file" class="form-control form-control-sm mb-1" accept="image/jpeg,image/png,image/gif,image/webp">
                            <input type="url" name="banner_url" class="form-control form-control-sm" placeholder="Or Banner URL (https://...)" value="<?= htmlspecialchars($view_profile['banner_url'] ?? '') ?>">
                            <?php if (!empty($view_profile['banner_url'])): ?>
                            <div class="form-check mt-1">
                                <input class="form-check-input" type="checkbox" name="clear_banner" value="1" id="clearBannerChk">
                                <label class="form-check-label small text-muted" for="clearBannerChk">Hapus banner saat ini</label>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if (!empty($profilePerks['allow_accent_color'])): ?>
                    <div class="mb-3 p-2 rounded-3 bg-light border">
                        <label class="form-label fw-bold small mb-1 d-block">Warna Aksen Profil (Basic+)</label>
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <input type="color" name="profile_accent" class="form-control form-control-color form-control-sm" value="<?= htmlspecialchars($profileAccent !== '' ? $profileAccent : '#0f172a', ENT_QUOTES, 'UTF-8') ?>" title="Pilih warna aksen">
                            <div class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" name="reset_accent" value="1" id="resetAccentChk" <?= $profileAccent === '' ? 'checked' : '' ?>>
                                <label class="form-check-label small text-muted" for="resetAccentChk">Default (tanpa warna aksen)</label>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($profilePerks['allow_mood_pill'])): ?>
                    <div class="mb-3 p-2 rounded-3 bg-light border">
                        <label class="form-label fw-bold small mb-1">Mood / Status Singkat (Super)</label>
                        <input type="text" name="mood_text" class="form-control form-control-sm" maxlength="60" placeholder="cth: ☕ Ngoding santai" value="<?= htmlspecialchars($view_profile['mood_text'] ?? '') ?>">
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($profilePerks['allow_badge_toggle'])): ?>
                    <div class="mb-3 p-2 rounded-3 bg-light border">
                        <input type="hidden" name="badge_toggle_submitted" value="1">
                        <label class="form-label fw-bold small mb-1 d-block">Sembunyikan Badge di Header Profil (Medium+)</label>
                        <div class="d-flex flex-wrap gap-2">
                            <?php foreach ($profileBadges as $pb):
                                if (empty($pb['owned'])) continue;
                                $isHiddenBadge = in_array($pb['key'], $hiddenBadges, true);
                            ?>
                            <label class="form-check form-check-inline small m-0">
                                <input class="form-check-input" type="checkbox" name="hidden_badges[]" value="<?= htmlspecialchars($pb['key'], ENT_QUOTES, 'UTF-8') ?>" <?= $isHiddenBadge ? 'checked' : '' ?>>
                                <span><?= htmlspecialchars($pb['label']) ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="d-flex justify-content-end">
                        <button type="submit" name="save_profile" value="1" class="btn btn-primary btn-sm rounded-pill px-4 fw-bold">
                            <i class="bi bi-check2-circle me-1"></i>Save Profile
                        </button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <div class="d-flex gap-4">
            <div><b><?= formatCompactCount($post_count) ?></b> <span class="text-muted">Posts</span></div>
            <div><b><?= formatCompactCount($f_ing) ?></b> <span class="text-muted">Following</span></div>
            <div><b><?= formatCompactCount($f_ers) ?></b> <span class="text-muted">Followers</span></div>
        </div>
    </div>
    <div class="profile-tabs">
        <div class="profile-tab-item active" onclick="switchTab('posts',this)">Posts</div>
        <div class="profile-tab-item" onclick="switchTab('badges',this)">Badges</div>
        <?php if ($is_me): ?>
        <div class="profile-tab-item" onclick="switchTab('analytics',this)">Analytics</div>
        <div class="profile-tab-item" onclick="switchTab('drafts',this)">Drafts</div>
        <?php endif; ?>
    </div>
</div>

<!-- Settings Modal -->
<div class="modal fade" id="settingsModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4" style="min-height:450px;">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-bold">Settings</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <div class="d-flex border-bottom">
                    <button class="flex-fill btn border-0 py-3 fw-bold settings-tab active" data-tab="account" onclick="switchSettingsTab(this, 'account')">Account</button>
                    <button class="flex-fill btn border-0 py-3 fw-bold settings-tab" data-tab="security" onclick="switchSettingsTab(this, 'security')">Security</button>
                    <button class="flex-fill btn border-0 py-3 fw-bold settings-tab" data-tab="moderation" onclick="switchSettingsTab(this, 'moderation')">Moderation</button>
                    <button class="flex-fill btn border-0 py-3 fw-bold settings-tab" data-tab="devices" onclick="switchSettingsTab(this, 'devices')">Devices</button>
                </div>
                
                <!-- Account Tab -->
                <div id="settings-account" class="settings-content p-3">
                    <form method="POST" action="../api/settings.php" id="accountForm">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="account">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Email</label>
                            <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($view_profile['email'] ?? '') ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Date of Birth</label>
                            <select name="date_of_birth" class="form-select" required>
                                <?php 
                                $current_dob = $view_profile['date_of_birth'] ?? '';
                                $years = range(1950, 2010);
                                foreach($years as $y): 
                                ?>
                                <option value="<?= $y ?>" <?= $current_dob == $y ? 'selected' : '' ?>><?= $y ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">New Password</label>
                            <input type="password" name="new_password" class="form-control" placeholder="Leave blank to keep current">
                        </div>
                        <button type="submit" class="btn btn-primary w-100 rounded-pill fw-bold">Save Changes</button>
                    </form>
                </div>
                
                <!-- Security Tab -->
                 <!-- INI TAB KEAMANAN, ISINYA PENGATURAN KEAMANAN GITU -->
                <div id="settings-security" class="settings-content p-3" style="display:none;">
                    <div class="d-flex justify-content-between align-items-center p-3 bg-light rounded-4 mb-3">
                        <div>
                            <div class="fw-bold">Multi-layered Security</div>
                            <div class="small text-muted">Require login every 1 hour</div>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="mlsToggle" <?= ($view_profile['multi_layer_security'] ?? 0) ? 'checked' : '' ?> onchange="toggleMLS(this)">
                        </div>
                    </div>
                    <div class="alert alert-info rounded-4">
                        <i class="bi bi-info-circle"></i> When enabled, you'll be automatically logged out every hour for security.
                    </div>

                    <?php
                    $canDmPrivacy = !empty($profilePerks['allow_dm_privacy']);
                    $canHideReadReceipt = !empty($profilePerks['allow_hide_read_receipt']);
                    ?>
                    <div class="p-3 bg-light rounded-4 mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <div class="fw-bold">Siapa Bisa Kirim DM</div>
                            <?php if (!$canDmPrivacy): ?><span class="badge bg-info text-dark">Medium+</span><?php endif; ?>
                        </div>
                        <div class="small text-muted mb-2">Batasi pesan masuk agar hanya dari akun yang saling follow (mutual).</div>
                        <select class="form-select form-select-sm" id="dmPrivacySelect" <?= $canDmPrivacy ? '' : 'disabled' ?> onchange="saveDmPrivacy(this)">
                            <option value="everyone" <?= (($view_profile['dm_privacy'] ?? 'everyone') === 'everyone') ? 'selected' : '' ?>>Semua Orang</option>
                            <option value="mutual" <?= (($view_profile['dm_privacy'] ?? 'everyone') === 'mutual') ? 'selected' : '' ?>>Hanya Mutual Follow</option>
                        </select>
                    </div>

                    <div class="d-flex justify-content-between align-items-center p-3 bg-light rounded-4 mb-2">
                        <div>
                            <div class="fw-bold">Sembunyikan Status Dibaca DM <?php if (!$canHideReadReceipt): ?><span class="badge bg-warning text-dark ms-1">Super</span><?php endif; ?></div>
                            <div class="small text-muted">Pengirim tidak melihat tanda centang sudah dibaca</div>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="hideReadReceiptToggle" <?= !empty($view_profile['hide_read_receipt']) ? 'checked' : '' ?> <?= $canHideReadReceipt ? '' : 'disabled' ?> onchange="toggleHideReadReceipt(this)">
                        </div>
                    </div>

                    <?php if ($is_me && isSuperAdmin()): ?>
                    <div class="p-3 bg-light rounded-4 mb-2">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <div class="fw-bold"><i class="bi bi-shield-lock-fill text-primary me-1"></i> PIN SuperAdmin (6 Digit)</div>
                        </div>
                        <div class="small text-muted mb-2">PIN keamanan untuk verifikasi akses akun SuperAdmin.</div>
                        <button type="button" class="btn btn-sm btn-outline-dark rounded-pill fw-semibold" onclick="document.getElementById('saPinChangeForm').classList.toggle('d-none')">
                            <i class="bi bi-key me-1"></i> Atur / Ubah PIN SuperAdmin
                        </button>
                        <form id="saPinChangeForm" class="d-none mt-3" onsubmit="handleSuperAdminPinChange(event)">
                            <div class="mb-2">
                                <label class="form-label small fw-semibold text-muted mb-1">PIN Saat Ini</label>
                                <input type="password" id="saCurrentPin" class="form-control form-control-sm" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" placeholder="6 digit angka (jika sudah ada)">
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold text-muted mb-1">PIN Baru (6 Digit)</label>
                                <input type="password" id="saNewPin" class="form-control form-control-sm" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" placeholder="6 digit angka baru" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold text-muted mb-1">Konfirmasi PIN Baru</label>
                                <input type="password" id="saConfirmPin" class="form-control form-control-sm" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" placeholder="Ulangi 6 digit angka baru" required>
                            </div>
                            <div id="saPinMsg" class="small mb-2 d-none"></div>
                            <button type="submit" class="btn btn-sm btn-dark rounded-pill fw-bold">
                                Simpan PIN
                            </button>
                        </form>
                    </div>
                    <?php endif; ?>
                </div>
                
                <!-- Moderation Tab -->
                <!-- INI TAB MODERASI DI OPSI PENGATURAN YANG ISINYA TENTANG KONTEN KONTEN GITU LAH POKOKNYA -->
                <div id="settings-moderation" class="settings-content p-3" style="display:none;">
                    <div class="d-flex justify-content-between align-items-center p-3 bg-light rounded-4 mb-3">
                        <div>
                            <div class="fw-bold">Spam Filter</div>
                            <div class="small text-muted">Hide repeated spam content</div>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="spamToggle" <?= ($view_profile['spam_filter'] ?? 0) ? 'checked' : '' ?> onchange="toggleSpam(this)">
                        </div>
                    </div>

                    <?php
                    $muteLimit = (int)($profilePerks['mute_word_limit'] ?? 5);
                    $muteWordsList = ($is_me && function_exists('getUserMutedWords')) ? getUserMutedWords($db, (int)$view_profile['id']) : [];
                    ?>
                    <div class="p-3 bg-light rounded-4 mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <div class="fw-bold">Keyword Mute (Filter Kata)</div>
                            <span class="badge bg-dark-subtle text-dark"><?= $muteLimit < 0 ? 'Unlimited' : ('Maks ' . $muteLimit . ' kata') ?></span>
                        </div>
                        <div class="small text-muted mb-2">Postingan berisi kata berikut akan disembunyikan dari feed kamu. Pisahkan dengan baris baru atau koma.</div>
                        <textarea id="muteWordsInput" class="form-control form-control-sm mb-2" rows="3" placeholder="spoiler&#10;promo&#10;iklan"><?= htmlspecialchars(implode("\n", $muteWordsList)) ?></textarea>
                        <button type="button" class="btn btn-dark btn-sm rounded-pill px-3" onclick="saveMuteWords()">Simpan Daftar Mute</button>
                    </div>

                    <button class="btn btn-outline-dark w-100 rounded-pill" onclick="refreshHomepage()">
                        <i class="bi bi-arrow-clockwise"></i> Refresh Homepage
                    </button>
                </div>

                <!-- Perangkat Tab -->
                <div id="settings-devices" class="settings-content p-3" style="display:none;">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div class="fw-bold">Connected Devices</div>
                        <button class="btn btn-dark rounded-pill btn-sm" onclick="startQRScanner()">
                            <i class="bi bi-qr-code"></i> Scan QR
                        </button>
                    </div>
                    <div id="deviceList">
                        <div class="text-center text-muted py-3">
                            <div class="spinner-border spinner-border-sm" role="status"></div> Loading devices...
                        </div>
                    </div>
                    <div id="qrScannerContainer" style="display:none;" class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <small class="fw-bold">Point camera at QR code</small>
                            <button class="btn btn-sm btn-outline-danger rounded-pill" onclick="stopQRScanner()">Cancel</button>
                        </div>
                        <div id="qr-reader" class="border rounded-4 overflow-hidden"></div>
                        <div id="qrScanResult" class="text-center mt-2 small"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.settings-tab.active { background:#f8f9fa; border-bottom:3px solid #000 !important; }
.settings-tab:hover { background:#f8f9fa; }
.device-item:last-child { border-bottom: none !important; }
#qr-reader video { border-radius: 16px !important; }
#qr-reader__dashboard_section_swaplink { display: none !important; }
#qr-reader__scan_region { min-height: 200px !important; }
#qr-reader__status_span { display: none !important; }
</style>

<script src="https://cdn.jsdelivr.net/npm/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">
function switchSettingsTab(btn, tab) {
    document.querySelectorAll('.settings-tab').forEach(t => t.classList.remove('active'));
    btn.classList.add('active');
    document.querySelectorAll('.settings-content').forEach(c => c.style.display = 'none');
    document.getElementById('settings-' + tab).style.display = 'block';
    if (tab === 'devices') loadDevices();
}

function loadDevices() {
    const list = document.getElementById('deviceList');
    fetch('../api/devices.php?action=list')
        .then(r => r.json())
        .then(data => {
            if (!data.success || !data.devices.length) {
                list.innerHTML = '<div class="text-center text-muted py-4"><i class="bi bi-phone fs-1 d-block mb-2"></i>No devices connected yet.<br><small>Login via QR from another device to see it here.</small></div>';
                return;
            }
            list.innerHTML = data.devices.map(d => {
                const icon = getBrowserIcon(d.browser);
                const time = timeAgo(d.last_login);
                return `<div class="device-item d-flex align-items-center justify-content-between p-3 border-bottom">
                    <div class="d-flex align-items-center gap-3">
                        <div class="fs-3 text-secondary">${icon}</div>
                        <div>
                            <div class="fw-bold">${escapeHtml(d.browser)}</div>
                            <small class="text-muted">${escapeHtml(d.device_name)} &middot; ${time}</small>
                        </div>
                    </div>
                    <button class="btn btn-outline-danger btn-sm rounded-pill" onclick="removeDevice(${d.id})"><i class="bi bi-trash3"></i></button>
                </div>`;
            }).join('');
        })
        .catch(() => {
            list.innerHTML = '<div class="text-center text-danger py-3">Failed to load devices</div>';
        });
}

function postProfileApi(endpoint, params) {
    const csrf = typeof getCsrfToken === 'function' ? getCsrfToken() : (window.POSTQUILY_CSRF || '');
    let body;
    if (params instanceof FormData) {
        body = params;
        if (!body.has('csrf_token')) body.append('csrf_token', csrf);
    } else {
        body = new URLSearchParams();
        Object.keys(params || {}).forEach(function(k) {
            body.set(k, String(params[k]));
        });
        body.set('csrf_token', csrf);
    }
    return fetch('../api/' + endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'X-CSRF-Token': csrf },
        body: body
    });
}

function removeDevice(id) {
    if (!confirm('Remove this device?')) return;
    const form = new FormData();
    form.append('action', 'remove');
    form.append('id', id);
    postProfileApi('devices.php', form)
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                triggerNotif('Device removed', 'info');
                loadDevices();
            }
        });
}

function getBrowserIcon(browser) {
    const icons = {
        'Chrome': '<i class="bi bi-window"></i>',
        'Firefox': '<i class="bi bi-window"></i>',
        'Safari': '<i class="bi bi-window"></i>',
        'Edge': '<i class="bi bi-window"></i>',
        'Opera': '<i class="bi bi-window"></i>',
        'Unknown': '<i class="bi bi-globe2"></i>'
    };
    return icons[browser] || '<i class="bi bi-globe2"></i>';
}

let html5QrScanner = null;

function startQRScanner() {
    const container = document.getElementById('qrScannerContainer');
    container.style.display = 'block';
    document.getElementById('qrScanResult').innerHTML = '';

    if (html5QrScanner) html5QrScanner.clear();

    html5QrScanner = new Html5Qrcode("qr-reader");
    html5QrScanner.start(
        { facingMode: "environment" },
        { fps: 10, qrbox: { width: 250, height: 250 } },
        onQRScanSuccess,
        onQRScanFailure
    ).catch(err => {
        document.getElementById('qrScanResult').innerHTML = '<span class="text-danger">Camera access denied or not available</span>';
    });
}

function stopQRScanner() {
    if (html5QrScanner) {
        html5QrScanner.stop().then(() => {
            html5QrScanner.clear();
            html5QrScanner = null;
        }).catch(() => {});
    }
    document.getElementById('qrScannerContainer').style.display = 'none';
    document.getElementById('qrScanResult').innerHTML = '';
}

function onQRScanSuccess(decodedText) {
    stopQRScanner();
    document.getElementById('qrScanResult').innerHTML = '<span class="text-success fw-bold"><i class="bi bi-check-circle"></i> QR detected! Processing...</span>';

    try {
        const data = JSON.parse(decodedText);
        if (!data.c || !data.t) throw new Error('Invalid format');

        const form = new FormData();
        form.append('action', 'approve');
        form.append('code', data.c);
        form.append('token', data.t);

        postProfileApi('qr_login.php', form)
            .then(r => r.json())
            .then(res => {
                if (res.success) {
                    document.getElementById('qrScanResult').innerHTML = '<span class="text-success fw-bold"><i class="bi bi-check-circle-fill"></i> Login approved!</span>';
                    setTimeout(() => { document.getElementById('qrScanResult').innerHTML = ''; }, 3000);
                } else {
                    document.getElementById('qrScanResult').innerHTML = '<span class="text-danger">' + escapeHtml(res.message) + '</span>';
                }
            })
            .catch(() => {
                document.getElementById('qrScanResult').innerHTML = '<span class="text-danger">Failed to approve login</span>';
            });
    } catch(e) {
        document.getElementById('qrScanResult').innerHTML = '<span class="text-danger">Invalid QR code</span>';
    }
}

function onQRScanFailure(err) {}

function toggleMLS(checkbox) {
    postProfileApi('settings.php', {
        action: 'mls',
        value: checkbox.checked ? 1 : 0
    }).then(r => r.json()).then(data => {
        if(data.success) {
            triggerNotif(checkbox.checked ? 'Multi-layered security enabled' : 'Multi-layered security disabled', 'info');
        }
    });
}

function toggleSpam(checkbox) {
    postProfileApi('settings.php', {
        action: 'spam',
        value: checkbox.checked ? 1 : 0
    }).then(r => r.json()).then(data => {
        if(data.success) {
            triggerNotif(checkbox.checked ? 'Spam filter enabled' : 'Spam filter disabled', 'info');
        }
    });
}

function saveDmPrivacy(selectEl) {
    postProfileApi('settings.php', {
        action: 'dm_privacy',
        value: selectEl.value
    }).then(r => r.json()).then(data => {
        if (data.success) {
            triggerNotif('Privasi DM diperbarui.', 'info');
        } else {
            alert(data.message || 'Gagal memperbarui privasi DM.');
        }
    });
}

function toggleHideReadReceipt(checkbox) {
    postProfileApi('settings.php', {
        action: 'read_receipt',
        value: checkbox.checked ? 1 : 0
    }).then(r => r.json()).then(data => {
        if (data.success) {
            triggerNotif(checkbox.checked ? 'Read receipt disembunyikan' : 'Read receipt ditampilkan', 'info');
        } else {
            checkbox.checked = !checkbox.checked;
            alert(data.message || 'Fitur ini khusus tier Super.');
        }
    });
}

function handleSuperAdminPinChange(e) {
    e.preventDefault();
    var cur = (document.getElementById('saCurrentPin') ? document.getElementById('saCurrentPin').value : '').trim();
    var nw = (document.getElementById('saNewPin') ? document.getElementById('saNewPin').value : '').trim();
    var cf = (document.getElementById('saConfirmPin') ? document.getElementById('saConfirmPin').value : '').trim();
    var msgEl = document.getElementById('saPinMsg');
    if (!msgEl) return;

    if (!/^\d{6}$/.test(nw)) {
        msgEl.className = 'small mb-2 text-danger';
        msgEl.textContent = 'PIN baru harus tepat 6 digit angka.';
        msgEl.classList.remove('d-none');
        return;
    }
    if (nw !== cf) {
        msgEl.className = 'small mb-2 text-danger';
        msgEl.textContent = 'Konfirmasi PIN tidak cocok.';
        msgEl.classList.remove('d-none');
        return;
    }

    postProfileApi('settings.php', {
        action: 'change_superadmin_pin',
        current_pin: cur,
        new_pin: nw,
        confirm_pin: cf
    }).then(r => r.json()).then(res => {
        if (res && res.success) {
            msgEl.className = 'small mb-2 text-success';
            msgEl.textContent = res.message || 'PIN berhasil disimpan!';
            msgEl.classList.remove('d-none');
            var form = document.getElementById('saPinChangeForm');
            if (form) form.reset();
            if (typeof triggerNotif === 'function') triggerNotif('PIN SuperAdmin berhasil diperbarui', 'success');
        } else {
            msgEl.className = 'small mb-2 text-danger';
            msgEl.textContent = (res && res.message) ? res.message : 'Gagal memperbarui PIN.';
            msgEl.classList.remove('d-none');
        }
    }).catch(() => {
        msgEl.className = 'small mb-2 text-danger';
        msgEl.textContent = 'Terjadi kesalahan sistem.';
        msgEl.classList.remove('d-none');
    });
}

function saveMuteWords() {
    const input = document.getElementById('muteWordsInput');
    if (!input) return;
    postProfileApi('settings.php', {
        action: 'mute_words',
        words: input.value
    }).then(r => r.json()).then(data => {
        if (data.success) {
            triggerNotif('Daftar mute kata disimpan (' + (data.words ? data.words.length : 0) + ').', 'info');
        } else {
            alert(data.error || data.message || 'Gagal menyimpan kata mute.');
        }
    });
}

function publishDraftNow(postId) {
    postProfileApi('drafts.php', { action: 'publish', post_id: postId })
        .then(r => r.json())
        .then(data => {
            if (data.success) window.location.reload();
            else alert(data.error || 'Gagal mempublikasikan draft.');
        });
}

function deleteDraftItem(postId) {
    if (!confirm('Hapus draft / jadwal posting ini?')) return;
    postProfileApi('drafts.php', { action: 'delete', post_id: postId })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const card = document.getElementById('draft-item-' + postId);
                if (card) card.remove();
            } else {
                alert(data.error || 'Gagal menghapus draft.');
            }
        });
}

function refreshHomepage() {
    window.location.href = '../index.php?refresh=1';
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function timeAgo(dateStr) {
    const now = new Date();
    const date = new Date(dateStr.replace(' ', 'T') + 'Z');
    const diff = Math.floor((now - date) / 1000);
    if (diff < 60) return 'just now';
    if (diff < 3600) return Math.floor(diff/60) + 'm ago';
    if (diff < 86400) return Math.floor(diff/3600) + 'h ago';
    return Math.floor(diff/86400) + 'd ago';
}
</script>

<div id="tab-posts">
<?php
$pinnedIds = function_exists('getUserPinnedPostIds') ? getUserPinnedPostIds($db, (int)$view_profile['id']) : [];
$maxPinsForUser = (int)($profilePerks['pin_post_limit'] ?? 1);
if ($maxPinsForUser >= 0) {
    $pinnedIds = array_slice($pinnedIds, 0, $maxPinsForUser);
}
$pinStyleForUser = (string)($profilePerks['pin_style'] ?? 'basic');

$ps = $db->prepare("
    SELECT posts.*, users.username, users.role, users.avatar_url, users.is_premium, users.mood_text, COALESCE(users.ql_level, 1) as ql_level
    FROM posts
    JOIN users ON posts.user_id=users.id
    WHERE users.username=:u AND COALESCE(posts.status, 'published')='published' AND posts.thread_parent_id IS NULL
    ORDER BY posts.created_at DESC
");
$ps->bindValue(':u', $view_profile['username']);
$res = $ps->execute();
$allProfilePosts = [];
while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
    $pid = (int)$row['id'];
    $pinPos = array_search($pid, $pinnedIds, true);
    if ($pinPos !== false) {
        $row['_is_pinned'] = true;
        $row['_pin_style'] = $pinStyleForUser;
        $row['_pin_rank'] = $pinPos;
    } else {
        $row['_is_pinned'] = false;
        $row['_pin_rank'] = 999999;
    }
    $allProfilePosts[] = $row;
}
usort($allProfilePosts, static function (array $a, array $b): int {
    if ($a['_pin_rank'] !== $b['_pin_rank']) {
        return $a['_pin_rank'] <=> $b['_pin_rank'];
    }
    return strcmp((string)$b['created_at'], (string)$a['created_at']);
});
if (function_exists('recordPostImpressions') && !empty($allProfilePosts)) {
    recordPostImpressions($db, $allProfilePosts, (int)($_SESSION['user_id'] ?? 0));
}
if (!empty($allProfilePosts)) {
    foreach ($allProfilePosts as $p) {
        echo renderPostHtml($p, $db);
    }
} else {
    echo '<div class="p-4 text-center text-muted">No posts yet.</div>';
}
?>
</div>

<?php if ($is_me): ?>
<div id="tab-analytics" style="display:none;" class="p-3">
    <?php $analytics = function_exists('getCreatorAnalytics') ? getCreatorAnalytics($db, (int)$view_profile['id']) : ['days' => 0]; ?>
    <?php if (empty($analytics['days'])): ?>
        <div class="card border rounded-4 p-4 text-center">
            <div class="fs-2 mb-2">📊</div>
            <h6 class="fw-bold mb-1">Creator Analytics (Basic+)</h6>
            <p class="small text-muted mb-3">Lihat jumlah views postingan, kunjungan profil, dan CTR tautan outbound mulai paket Basic.</p>
            <a href="../member/" class="btn btn-primary btn-sm rounded-pill px-4 mx-auto">Lihat Paket Membership</a>
        </div>
    <?php else: ?>
        <div class="row g-2 mb-3">
            <div class="col-6 col-md-3">
                <div class="p-3 rounded-4 border bg-light">
                    <div class="small text-muted">Views (<?= (int)$analytics['days'] ?>h)</div>
                    <div class="fs-4 fw-bold"><?= number_format((int)($analytics['total_views'] ?? 0)) ?></div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="p-3 rounded-4 border bg-light">
                    <div class="small text-muted">Total Views</div>
                    <div class="fs-4 fw-bold"><?= number_format((int)($analytics['all_time_views'] ?? ($analytics['total_views'] ?? 0))) ?></div>
                </div>
            </div>
            <?php if ((int)$analytics['days'] >= 7): ?>
            <div class="col-6 col-md-3">
                <div class="p-3 rounded-4 border bg-light">
                    <div class="small text-muted">Profile Visits (<?= (int)$analytics['days'] ?>h)</div>
                    <div class="fs-4 fw-bold"><?= number_format((int)($analytics['profile_visits'] ?? 0)) ?></div>
                </div>
            </div>
            <?php endif; ?>
            <?php if (!empty($analytics['allow_link_ctr'])): ?>
            <div class="col-6 col-md-3">
                <div class="p-3 rounded-4 border bg-light">
                    <div class="small text-muted">Link CTR</div>
                    <div class="fs-4 fw-bold"><?= number_format((float)($analytics['ctr_pct'] ?? 0), 1) ?>%</div>
                    <div class="small text-muted"><?= number_format((int)($analytics['total_link_clicks'] ?? 0)) ?> klik</div>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <h6 class="fw-bold mb-2">Postingan Teratas</h6>
        <?php if (empty($analytics['top_posts'])): ?>
            <div class="text-muted small">Belum ada data tayangan postingan.</div>
        <?php else: ?>
            <div class="list-group rounded-4 overflow-hidden">
                <?php foreach ($analytics['top_posts'] as $tp):
                    $tpUrl = function_exists('buildPostPath') ? buildPostPath($tp + ['username' => $view_profile['username']], $db, '../') : ('../post/?id=' . (int)$tp['id']);
                ?>
                <a href="<?= htmlspecialchars($tpUrl, ENT_QUOTES, 'UTF-8') ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-2">
                    <div class="text-truncate small"><?= htmlspecialchars(mb_substr((string)$tp['content'], 0, 90)) ?: 'Media post' ?></div>
                    <div class="d-flex align-items-center gap-2 flex-shrink-0">
                        <span class="badge bg-dark-subtle text-dark rounded-pill"><?= number_format((int)$tp['views_count']) ?> views</span>
                        <?php if (!empty($analytics['allow_link_ctr'])): ?>
                        <span class="badge bg-primary-subtle text-primary rounded-pill"><?= number_format((int)$tp['link_clicks']) ?> klik</span>
                        <?php endif; ?>
                    </div>
                </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<div id="tab-drafts" style="display:none;" class="p-3">
    <?php
    $draftLimit = (int)($profilePerks['draft_limit'] ?? 0);
    $draftItems = function_exists('getUserDraftsAndScheduled') ? getUserDraftsAndScheduled($db, (int)$view_profile['id']) : [];
    ?>
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0">Draft & Post Terjadwal</h6>
        <span class="badge bg-dark-subtle text-dark rounded-pill">
            <?= $draftLimit < 0 ? 'Unlimited' : ($draftLimit === 0 ? 'Medium+' : ('Maks ' . $draftLimit . ' draft')) ?>
        </span>
    </div>
    <?php if (empty($draftItems)): ?>
        <div class="p-4 text-center text-muted border rounded-4">Belum ada draft atau postingan terjadwal.</div>
    <?php else: ?>
        <?php foreach ($draftItems as $d): ?>
        <div class="card border rounded-4 p-3 mb-2" id="draft-item-<?= (int)$d['id'] ?>">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="badge <?= $d['status'] === 'scheduled' ? 'bg-info text-dark' : 'bg-secondary' ?> rounded-pill">
                    <?= $d['status'] === 'scheduled' ? ('Terjadwal: ' . htmlspecialchars((string)$d['scheduled_at'])) : 'Draft' ?>
                </span>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-primary btn-sm rounded-pill" onclick="publishDraftNow(<?= (int)$d['id'] ?>)">Publish Sekarang</button>
                    <button type="button" class="btn btn-outline-danger btn-sm rounded-pill" onclick="deleteDraftItem(<?= (int)$d['id'] ?>)">Hapus</button>
                </div>
            </div>
            <div class="small text-dark mt-1"><?= nl2br(htmlspecialchars((string)$d['content'])) ?></div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
<?php endif; ?>

<div id="tab-badges" style="display:none;">
<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(100px,1fr));gap:15px;padding:20px;">
    <?php foreach ($profileBadges as $pb):
        $isOwned = !empty($pb['owned']);
        $mediaFilter = $isOwned ? '' : 'filter:grayscale(1);opacity:0.42;';
        $labelColor = $isOwned ? $pb['color'] : '#9ca3af';
    ?>
    <div class="text-center badge-item<?= $isOwned ? '' : ' badge-item-locked' ?>" onclick="showBadgeInfo('<?= htmlspecialchars($pb['key'], ENT_QUOTES, 'UTF-8') ?>','<?= htmlspecialchars($pb['label'], ENT_QUOTES, 'UTF-8') ?>','<?= htmlspecialchars($pb['desc'], ENT_QUOTES, 'UTF-8') ?>',<?= $isOwned ? 'true' : 'false' ?>)" style="cursor:pointer;">
        <?php if ($pb['type'] === 'svg'): ?>
        <div style="width:60px;height:60px;margin:0 auto 5px;display:flex;align-items:center;justify-content:center;<?= $mediaFilter ?>"><?= getRoleBadgeSvg($pb['key'], (int)$pb['svgSizeTab']) ?></div>
        <?php else: ?>
        <img src="<?= htmlspecialchars($pb['img'], ENT_QUOTES, 'UTF-8') ?>" style="width:60px;height:60px;margin-bottom:5px;<?= $mediaFilter ?>" alt="<?= htmlspecialchars($pb['label']) ?>">
        <?php endif; ?>
        <div style="font-size:.8rem;font-weight:600;color:<?= $labelColor ?>;"><?= htmlspecialchars($pb['label']) ?></div>
    </div>
    <?php endforeach; ?>
</div>
</div>

<!-- Modal View Highlight (Sorotan) -->
<div class="modal fade" id="vHighlight" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content bg-dark border-0 rounded-4 overflow-hidden position-relative shadow-lg" style="max-width: 440px; margin: auto;">
            <!-- Top bar -->
            <div class="position-absolute top-0 start-0 w-100 p-3 d-flex justify-content-between align-items-center z-3" style="background: linear-gradient(180deg, rgba(0,0,0,0.75) 0%, transparent 100%);">
                <div class="d-flex align-items-center gap-2" style="min-width: 0;">
                    <div style="width: 34px; height: 34px; border-radius: 10px; overflow: hidden; border: 1.5px solid #fff; flex-shrink: 0;">
                        <?php if (!empty($avatarSrc)): ?>
                            <img src="<?= htmlspecialchars($avatarSrc) ?>" style="width: 100%; height: 100%; object-fit: cover;">
                        <?php else: ?>
                            <div class="bg-primary text-white d-flex align-items-center justify-content-center fw-bold" style="width: 100%; height: 100%; font-size: .85rem;">
                                <?= strtoupper(substr($view_profile['username'], 0, 1)) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div style="min-width: 0;">
                        <div class="text-white fw-bold small text-truncate" id="hlUser">@<?= htmlspecialchars($view_profile['username']) ?></div>
                        <div class="text-white-50 text-truncate" style="font-size: .72rem;" id="hlTitle">Sorotan</div>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <?php if ($is_me): ?>
                    <form method="POST" id="hlDeleteForm" onsubmit="return confirm('Apakah Anda yakin ingin menghapus sorotan ini?');" style="margin: 0;">
                        <?= csrfField() ?>
                        <input type="hidden" name="delete_highlight_id" id="hlDeleteId" value="">
                        <button type="submit" class="btn btn-sm btn-outline-danger border-0 rounded-circle text-white p-1" title="Hapus Sorotan" style="background: rgba(220,53,69,0.4); width: 30px; height: 30px; display: inline-flex; align-items: center; justify-content: center;">
                            <i class="bi bi-trash3-fill" style="font-size: .82rem;"></i>
                        </button>
                    </form>
                    <?php endif; ?>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>
            <!-- Image content -->
            <div class="d-flex align-items-center justify-content-center bg-black" style="min-height: 420px; max-height: 80vh;">
                <img id="hlImg" src="" class="w-100" style="max-height: 80vh; object-fit: contain;">
            </div>
        </div>
    </div>
</div>

<?php if ($is_me): ?>
<!-- Modal Add Highlight (Sorotan) -->
<div class="modal fade" id="addHighlightModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 p-4 shadow">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold m-0"><i class="bi bi-stars text-warning me-1"></i>Tambah Sorotan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <?= csrfField() ?>
                <div class="mb-3">
                    <label class="form-label fw-bold small">Judul Sorotan</label>
                    <input type="text" name="highlight_title" class="form-control form-control-sm rounded-3" maxlength="20" placeholder="cth: Liburan, Musik, Kenangan (default: Sorotan)">
                    <div class="form-text" style="font-size: .72rem;">Maksimal 20 karakter.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-bold small">Gambar Sorotan <span class="text-danger">*</span></label>
                    <input type="file" name="highlight_image" class="form-control form-control-sm rounded-3" accept="image/jpeg,image/png,image/gif,image/webp" required>
                    <div class="form-text" style="font-size: .72rem;">Format: JPG, PNG, WEBP, GIF (maks 10MB)</div>
                </div>
                <div class="d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" name="create_highlight" value="1" class="btn btn-sm btn-primary rounded-pill px-4 fw-bold">
                        <i class="bi bi-upload me-1"></i>Simpan Sorotan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="modal fade" id="badgeInfoModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-5 p-4 text-center">
            <div id="badgeInfoSvgWrap" style="width:80px;height:80px;margin:0 auto 15px;display:none;align-items:center;justify-content:center;"></div>
            <img id="badgeInfoImg" src="" style="width:80px;height:80px;margin:0 auto 15px;">
            <h5 class="fw-bold mb-1" id="badgeInfoTitle"></h5>
            <div class="mb-2"><span id="badgeInfoStatus" class="badge rounded-pill px-2 py-1" style="font-size:.72rem;"></span></div>
            <p class="text-muted" id="badgeInfoDesc"></p>
            <button type="button" class="btn btn-primary rounded-pill px-4" data-bs-dismiss="modal"><?= $badgeLang === 'en' ? 'Close' : 'Tutup' ?></button>
        </div>
    </div>
</div>

<script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">
function showBadgeInfo(badge, title, desc, owned = true) {
    document.getElementById('badgeInfoTitle').innerText = title;
    document.getElementById('badgeInfoDesc').innerText = desc;
    const statusEl = document.getElementById('badgeInfoStatus');
    if (statusEl) {
        statusEl.textContent = owned
            ? <?= json_encode($badgeLang === 'en' ? 'Owned' : 'Dimiliki') ?>
            : <?= json_encode($badgeLang === 'en' ? 'Not owned yet' : 'Belum dimiliki') ?>;
        statusEl.style.background = owned ? '#dcfce7' : '#f3f4f6';
        statusEl.style.color = owned ? '#15803d' : '#6b7280';
    }
    const roleBadgeSvgs = {
        'developer': <?= json_encode(getRoleBadgeSvg('developer', 76)) ?>,
        'admin': <?= json_encode(getRoleBadgeSvg('admin', 76)) ?>,
        'moderator': <?= json_encode(getRoleBadgeSvg('moderator', 76)) ?>,
        'medium': <?= json_encode(getRoleBadgeSvg('medium', 72)) ?>,
        'basic': <?= json_encode(getRoleBadgeSvg('basic', 76)) ?>,
        'prototype': <?= json_encode(getRoleBadgeSvg('prototype', 76)) ?>
    };
    const badgeImages = {
        'early': 'https://cdn-icons-png.flaticon.com/512/2583/2583344.png',
        'verified': 'https://cdn-icons-png.flaticon.com/512/6270/6270515.png',
        'active': 'https://cdn-icons-png.flaticon.com/512/3176/3176366.png',
        'popular': 'https://cdn-icons-png.flaticon.com/512/1380/1380338.png',
        'developer': 'https://cdn-icons-png.flaticon.com/512/1803/1803671.png',
        'premium': 'https://cdn-icons-png.flaticon.com/512/8662/8662148.png'
    };
    const svgWrap = document.getElementById('badgeInfoSvgWrap');
    const imgEl = document.getElementById('badgeInfoImg');
    const mediaFilter = owned ? '' : 'grayscale(1)';
    const mediaOpacity = owned ? '1' : '0.45';
    if (roleBadgeSvgs[badge]) {
        svgWrap.innerHTML = roleBadgeSvgs[badge];
        svgWrap.style.display = 'flex';
        svgWrap.style.filter = mediaFilter;
        svgWrap.style.opacity = mediaOpacity;
        imgEl.style.display = 'none';
    } else {
        svgWrap.innerHTML = '';
        svgWrap.style.display = 'none';
        imgEl.src = badgeImages[badge] || '';
        imgEl.style.display = 'block';
        imgEl.style.filter = mediaFilter;
        imgEl.style.opacity = mediaOpacity;
    }
    new bootstrap.Modal(document.getElementById('badgeInfoModal')).show();
}

function openHighlight(url, title, user, id) {
    var imgEl = document.getElementById('hlImg');
    if (imgEl) imgEl.src = url;
    var userEl = document.getElementById('hlUser');
    if (userEl) userEl.innerText = '@' + user;
    var titleEl = document.getElementById('hlTitle');
    if (titleEl) titleEl.innerText = title || 'Sorotan';
    var delEl = document.getElementById('hlDeleteId');
    if (delEl) delEl.value = id;
    var modalEl = document.getElementById('vHighlight');
    if (modalEl) {
        var modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
        modal.show();
    }
}
</script>

<?php require '../includes/footer.php'; ?>
