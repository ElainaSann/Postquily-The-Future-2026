<?php
$root_path = ''; $api_path = 'api/'; $home_url = 'index.php';
$current_page = 'home'; $page_title = 'Home';
require 'includes/config.php';
require 'includes/functions.php';
require_once 'includes/laman_bridge.php';
require 'includes/stiker_config.php';
require 'includes/auth_handler.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SESSION['user_id'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token');
    }
    if (isset($_POST['create_post']) || isset($_POST['save_draft'])) {
        $uid = (int)$_SESSION['user_id'];
        $postPerks = getUserTierPerks($db, $uid);
        $charLimit = (int)($postPerks['post_char_limit'] ?? 500);
        $threadMaxParts = (int)($postPerks['thread_max_parts'] ?? 3);
        $maxPostImgs = (int)($postPerks['max_post_images'] ?? 1);
        $pollMaxOpts = (int)($postPerks['poll_max_options'] ?? 2);
        $pollMaxDays = (int)($postPerks['poll_max_days'] ?? 1);
        $draftLimit = (int)($postPerks['draft_limit'] ?? 0);
        $allowSchedule = !empty($postPerks['allow_schedule']);

        $isDraft = isset($_POST['save_draft']);
        $rawSchedule = trim((string)($_POST['scheduled_at'] ?? ''));
        $postStatus = 'published';
        $scheduledUtc = '';

        if ($isDraft) {
            if ($draftLimit === 0) {
                $error_msg = 'Simpan Draft tersedia mulai paket Medium.';
            } elseif ($draftLimit > 0 && getUserDraftCount($db, $uid) >= $draftLimit) {
                $error_msg = "Batas draft tercapai ({$draftLimit} draft untuk paket kamu).";
            } else {
                $postStatus = 'draft';
            }
        } elseif ($rawSchedule !== '') {
            if (!$allowSchedule) {
                $error_msg = 'Jadwalkan Post tersedia khusus paket Super.';
            } else {
                try {
                    $userTz = new DateTimeZone(getEffectiveTimezone());
                    $schedDt = new DateTimeImmutable($rawSchedule, $userTz);
                    $schedUtcDt = $schedDt->setTimezone(new DateTimeZone('UTC'));
                    if ($schedUtcDt->getTimestamp() > time() + 30) {
                        $postStatus = 'scheduled';
                        $scheduledUtc = $schedUtcDt->format('Y-m-d H:i:s');
                    }
                } catch (Throwable $e) {
                    $error_msg = 'Format waktu jadwal tidak valid.';
                }
            }
        }

        $content = (string)($_POST['content'] ?? '');
        if (!isset($error_msg) && pqStrLen($content) > $charLimit) {
            $error_msg = "Panjang post melebihi batas {$charLimit} karakter untuk paket kamu.";
        }

        $threadExtras = [];
        $rawThreadParts = $_POST['thread_parts'] ?? [];
        if (is_array($rawThreadParts)) {
            foreach ($rawThreadParts as $tp) {
                $tpText = trim((string)$tp);
                if ($tpText === '') {
                    continue;
                }
                if (pqStrLen($tpText) > $charLimit) {
                    $error_msg = "Salah satu bagian utas melebihi {$charLimit} karakter.";
                    break;
                }
                $threadExtras[] = $tpText;
            }
        }
        if (!isset($error_msg) && $threadMaxParts > 0 && (count($threadExtras) + 1) > $threadMaxParts) {
            $error_msg = "Maksimal {$threadMaxParts} bagian utas Berantai untuk paket kamu.";
        }

        if (!isset($error_msg)) {
            $moderation = checkContentModeration($db, $uid, $content);
            if (!$moderation['allowed']) {
                $error_msg = $moderation['message'];
            } elseif (isset($moderation['censored']) && $moderation['censored']) {
                $warning_msg = $moderation['message'];
                $content = censorMessage($content)['text'];
            }
            if (!isset($error_msg) && !empty($threadExtras)) {
                foreach ($threadExtras as $ti => $tpVal) {
                    $tpMod = checkContentModeration($db, $uid, $tpVal);
                    if (!$tpMod['allowed']) {
                        $error_msg = $tpMod['message'];
                        break;
                    }
                    if (!empty($tpMod['censored'])) {
                        $warning_msg = $tpMod['message'];
                        $threadExtras[$ti] = censorMessage($tpVal)['text'];
                    }
                }
            }
        }

        if (!isset($error_msg)) {
            $linkUrl = ''; $linkTitle = ''; $linkDescription = ''; $linkImage = '';
            $firstUrl = extractFirstUrl($content);
            if ($firstUrl !== '') {
                $linkMeta = fetchLinkMeta($firstUrl);
                $linkUrl = $linkMeta['url'];
                $linkTitle = $linkMeta['title'];
                $linkDescription = $linkMeta['description'];
                $linkImage = $linkMeta['image'];
            }

            $uploadedPaths = [];
            $allowGif = !empty($postPerks['allow_gif_post']);
            if (!empty($_FILES['post_images']['name'])) {
                $names = $_FILES['post_images']['name'];
                if (is_array($names)) {
                    $fileCount = 0;
                    foreach ($names as $idx => $nm) {
                        if ((string)$nm !== '' && (int)($_FILES['post_images']['error'][$idx] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                            $fileCount++;
                        }
                    }
                    if ($fileCount > $maxPostImgs) {
                        $error_msg = "Paket kamu maksimal {$maxPostImgs} gambar per post.";
                    } else {
                        foreach ($names as $idx => $nm) {
                            if ((string)$nm === '' || (int)($_FILES['post_images']['error'][$idx] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                                continue;
                            }
                            $singleFile = [
                                'name' => $_FILES['post_images']['name'][$idx],
                                'type' => $_FILES['post_images']['type'][$idx] ?? '',
                                'tmp_name' => $_FILES['post_images']['tmp_name'][$idx] ?? '',
                                'error' => $_FILES['post_images']['error'][$idx] ?? UPLOAD_ERR_NO_FILE,
                                'size' => $_FILES['post_images']['size'][$idx] ?? 0,
                            ];
                            $upRes = handleImageUpload($singleFile, $allowGif);
                            if (!$upRes['success']) {
                                $error_msg = $upRes['error'];
                                break;
                            }
                            $uploadedPaths[] = $upRes['path'];
                        }
                    }
                }
            } elseif (!empty($_FILES['post_image']['name'])) {
                $uploadResult = handleImageUpload($_FILES['post_image'], $allowGif);
                if (!$uploadResult['success']) {
                    $error_msg = $uploadResult['error'];
                } else {
                    $uploadedPaths[] = $uploadResult['path'];
                }
            } elseif (!empty(trim((string)($_POST['image_url'] ?? '')))) {
                $imageUrl = trim((string)$_POST['image_url']);
                if (filter_var($imageUrl, FILTER_VALIDATE_URL)) {
                    $uploadedPaths[] = $imageUrl;
                } else {
                    $error_msg = 'Invalid image URL.';
                }
            }
            $imagePath = $uploadedPaths[0] ?? '';
            $imagesJson = json_encode($uploadedPaths);

            $placeData = null;
            $rawPlaceSlug = trim((string)($_POST['place_slug'] ?? ''));
            if ($rawPlaceSlug !== '') {
                $placeData = findLamanPlaceBySlug($rawPlaceSlug, $db);
            }
            $rawStickerPath = trim((string)($_POST['sticker_path'] ?? ''));
            $stickerPath = '';
            if ($rawStickerPath !== '') {
                if (userOwnsSticker($stiker_db, $uid, $rawStickerPath)) {
                    $stickerPath = ltrim($rawStickerPath, '/');
                } else {
                    $error_msg = 'Stiker tidak valid atau bukan file GIF.';
                }
            }

            $poll_options = trim((string)($_POST['poll_options'] ?? ''));
            $poll_color = trim((string)($_POST['poll_bar_color'] ?? '#0d6efd'));
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $poll_color)) {
                $poll_color = '#0d6efd';
            }
            $pollDays = max(1, min($pollMaxDays, (int)($_POST['poll_duration_days'] ?? 1)));
            $pollExpiresAt = gmdate('Y-m-d H:i:s', time() + ($pollDays * 86400));

            $parsedPollOpts = [];
            if ($poll_options !== '') {
                $rawPollOpts = [];
                if (str_starts_with($poll_options, '[')) {
                    $decodedOpts = json_decode($poll_options, true);
                    if (is_array($decodedOpts)) {
                        $rawPollOpts = $decodedOpts;
                    }
                }
                if (empty($rawPollOpts)) {
                    $rawPollOpts = explode('||', $poll_options);
                }
                foreach ($rawPollOpts as $rawOpt) {
                    $trimmedOpt = trim((string)$rawOpt);
                    if ($trimmedOpt !== '') {
                        $parsedPollOpts[] = function_exists('mb_substr') ? mb_substr($trimmedOpt, 0, 100) : substr($trimmedOpt, 0, 100);
                    }
                    if (count($parsedPollOpts) >= $pollMaxOpts) {
                        break;
                    }
                }
                if (count($parsedPollOpts) < 2) {
                    $parsedPollOpts = [];
                }
            }
            $hasValidPoll = count($parsedPollOpts) >= 2 && count($parsedPollOpts) <= $pollMaxOpts;
            if (!isset($error_msg) && trim($content) === '' && $imagePath === '' && $stickerPath === '' && !$placeData && !$hasValidPoll) {
                $error_msg = 'Tulis sesuatu atau tambahkan gambar/stiker/polling terlebih dahulu.';
            }

            if (!isset($error_msg)) {
                $isQa = (strpos($content, '?') !== false) ? 1 : 0;
                $qaStatus = $isQa ? 'open' : '';
                $stmt = $db->prepare('INSERT INTO posts (user_id, content, image_url, images_json, link_url, link_title, link_description, link_image, place_slug, place_name, place_address, place_tagline, place_image, place_price_range, place_order_url, sticker_path, status, scheduled_at, thread_order, is_qa, qa_status) VALUES (:u,:c,:i,:ij,:lu,:lt,:ld,:li,:ps,:pn,:pa,:pt,:pi,:pp,:pu,:sp,:st,:sa,0,:iq,:qs)');
                $stmt->bindValue(':u', $uid, SQLITE3_INTEGER);
                $stmt->bindValue(':c', $content, SQLITE3_TEXT);
                $stmt->bindValue(':i', $imagePath, SQLITE3_TEXT);
                $stmt->bindValue(':ij', $imagesJson, SQLITE3_TEXT);
                $stmt->bindValue(':lu', $linkUrl, SQLITE3_TEXT);
                $stmt->bindValue(':lt', $linkTitle, SQLITE3_TEXT);
                $stmt->bindValue(':ld', $linkDescription, SQLITE3_TEXT);
                $stmt->bindValue(':li', $linkImage, SQLITE3_TEXT);
                $stmt->bindValue(':ps', $placeData ? (string)$placeData['slug'] : '', SQLITE3_TEXT);
                $stmt->bindValue(':pn', $placeData ? (string)$placeData['name'] : '', SQLITE3_TEXT);
                $stmt->bindValue(':pa', $placeData ? (string)$placeData['address'] : '', SQLITE3_TEXT);
                $stmt->bindValue(':pt', $placeData ? (string)$placeData['tagline'] : '', SQLITE3_TEXT);
                $stmt->bindValue(':pi', $placeData ? ((string)($placeData['logo_url'] ?: $placeData['cover_image_url'])) : '', SQLITE3_TEXT);
                $stmt->bindValue(':pp', $placeData ? (string)$placeData['price_range'] : '', SQLITE3_TEXT);
                $stmt->bindValue(':pu', $placeData ? (string)$placeData['go_url'] : '', SQLITE3_TEXT);
                $stmt->bindValue(':sp', $stickerPath, SQLITE3_TEXT);
                $stmt->bindValue(':st', $postStatus, SQLITE3_TEXT);
                $stmt->bindValue(':sa', $scheduledUtc, SQLITE3_TEXT);
                $stmt->bindValue(':iq', $isQa, SQLITE3_INTEGER);
                $stmt->bindValue(':qs', $qaStatus, SQLITE3_TEXT);
                $stmt->execute();

                $new_post_id = (int)$db->lastInsertRowID();
                $newPostCode = function_exists('ensurePostPublicCode') ? ensurePostPublicCode($db, $new_post_id) : '';

                if ($postStatus === 'published' && !empty($threadExtras)) {
                    $upRoot = $db->prepare('UPDATE posts SET thread_root_id = :rid WHERE id = :id');
                    $upRoot->bindValue(':rid', $new_post_id, SQLITE3_INTEGER);
                    $upRoot->bindValue(':id', $new_post_id, SQLITE3_INTEGER);
                    $upRoot->execute();

                    $prevId = $new_post_id;
                    foreach ($threadExtras as $idx => $tpText) {
                        $tStmt = $db->prepare("INSERT INTO posts (user_id, content, status, thread_root_id, thread_parent_id, thread_order) VALUES (:u, :c, 'published', :rid, :pid, :ord)");
                        $tStmt->bindValue(':u', $uid, SQLITE3_INTEGER);
                        $tStmt->bindValue(':c', $tpText, SQLITE3_TEXT);
                        $tStmt->bindValue(':rid', $new_post_id, SQLITE3_INTEGER);
                        $tStmt->bindValue(':pid', $prevId, SQLITE3_INTEGER);
                        $tStmt->bindValue(':ord', $idx + 1, SQLITE3_INTEGER);
                        $tStmt->execute();
                        $prevId = (int)$db->lastInsertRowID();
                        if (function_exists('ensurePostPublicCode')) {
                            ensurePostPublicCode($db, $prevId);
                        }
                    }
                }

                if ($hasValidPoll) {
                    $p_stmt = $db->prepare('INSERT INTO polls (post_id, options, bar_color, expires_at) VALUES (:pid,:opts,:color,:exp)');
                    $p_stmt->bindValue(':pid', $new_post_id, SQLITE3_INTEGER);
                    $p_stmt->bindValue(':opts', json_encode($parsedPollOpts), SQLITE3_TEXT);
                    $p_stmt->bindValue(':color', $poll_color, SQLITE3_TEXT);
                    $p_stmt->bindValue(':exp', $pollExpiresAt, SQLITE3_TEXT);
                    $p_stmt->execute();
                }

                if ($postStatus === 'published') {
                    if ($placeData !== null) {
                        registerPostquilyPlaceShare($placeData, $new_post_id, (string)($_SESSION['username'] ?? ''), $content, $db);
                    }
                    if (function_exists('recordUserQlAction')) {
                        recordUserQlAction($db, $uid, 'post');
                    }
                    $notifPostUrl = ($newPostCode !== '')
                        ? ('../' . rawurlencode((string)($_SESSION['username'] ?? '')) . '/status/' . rawurlencode($newPostCode))
                        : "../post/?id=$new_post_id";
                    $f_stmt = $db->prepare('SELECT follower_id FROM follows WHERE following_id = :u');
                    $f_stmt->bindValue(':u', $uid, SQLITE3_INTEGER);
                    $followers = $f_stmt->execute();
                    while ($f = $followers->fetchArray(SQLITE3_ASSOC)) {
                        sendNotification($db, $f['follower_id'], $uid, 'post', "@{$_SESSION['username']} baru saja mengunggah post baru.", $notifPostUrl);
                    }
                }

                if ($postStatus === 'draft') {
                    header('Location: profile/' . urlencode($_SESSION['username']) . '?draft_saved=1');
                    exit;
                } elseif ($postStatus === 'scheduled') {
                    header('Location: profile/' . urlencode($_SESSION['username']) . '?scheduled=1');
                    exit;
                }
                header('Location: index.php');
                exit;
            }
        }
    }
    if (isset($_POST['create_story'])) {
        $allowGif = isPremiumUser($db, (int)$_SESSION['user_id']);
        $uploadResult = handleImageUpload($_FILES['story_image'], $allowGif);
        if ($uploadResult['success']) {
            $stmt = $db->prepare('INSERT INTO stories (user_id, image_url) VALUES (:u,:i)');
            $stmt->bindValue(':u', (int)$_SESSION['user_id']);
            $stmt->bindValue(':i', $uploadResult['path']);
            $stmt->execute();
            header('Location: index.php'); exit;
        } else {
            $error_msg = $uploadResult['error'];
        }
    }
}

$storyList = [];
if (isset($_SESSION['user_id'])) {
    $uid = (int)$_SESSION['user_id'];
    $stmt = $db->prepare('SELECT stories.*, users.username FROM stories JOIN users ON stories.user_id=users.id JOIN follows ON stories.user_id=follows.following_id WHERE follows.follower_id=:u AND stories.created_at>=datetime("now","-1 day") GROUP BY stories.user_id ORDER BY stories.created_at DESC');
    $stmt->bindValue(':u', $uid, SQLITE3_INTEGER);
    $storyRes = $stmt->execute();
    while ($storyRow = $storyRes->fetchArray(SQLITE3_ASSOC)) {
        $storyList[] = $storyRow;
    }
}

$siteUrl = function_exists('getSiteUrl') ? getSiteUrl() : 'https://postquily.com';
$page_title = 'Home';
$meta_description = 'Postquily adalah platform media sosial untuk berbagi cerita, berdiskusi di faksi, check-in harian, dan berinteraksi secara real-time.';
$canonical_url = $siteUrl . '/';
$json_ld = [
    '@context' => 'https://schema.org',
    '@type' => 'WebSite',
    'name' => 'Postquily',
    'alternateName' => ['Postquily Social', 'Postquily App'],
    'url' => $siteUrl . '/',
    'description' => $meta_description,
    'potentialAction' => [
        '@type' => 'SearchAction',
        'target' => [
            '@type' => 'EntryPoint',
            'urlTemplate' => $siteUrl . '/search/?q={search_term_string}&type=posts',
        ],
        'query-input' => 'required name=search_term_string',
    ],
];

require 'includes/header.php';
?>
<?php if (isset($error_msg)): ?>
<div class="alert alert-danger border-0 rounded-4 mx-3 mt-3 mb-0 small d-lg-none" role="alert"><?= htmlspecialchars($error_msg) ?></div>
<?php endif; ?>

<?php if (isset($_SESSION['user_id'])):
    $composePerks = getUserTierPerks($db, (int)$_SESSION['user_id']);
    $cCharLim = (int)($composePerks['post_char_limit'] ?? 500);
    $cMaxImgs = (int)($composePerks['max_post_images'] ?? 1);
    $cThreadMax = (int)($composePerks['thread_max_parts'] ?? 3);
?>
<div class="compose-area d-none d-sm-block">
    <div class="d-flex gap-3">
        <div class="modern-avatar"><?= getAvatarHtml($_SESSION['username'], $_SESSION['avatar_url'] ?? '', 48) ?></div>
        <div class="flex-grow-1">
            <form method="POST" enctype="multipart/form-data" id="composeForm">
                <?= csrfField() ?>
                <textarea name="content" class="compose-input js-post-char-input" data-counter-target="composeCharCount" maxlength="<?= $cCharLim ?>" placeholder="What's on your mind? Use #hashtag or @mention"></textarea>
                <div class="d-flex justify-content-between align-items-center mb-2" style="font-size:.73rem;">
                    <span class="text-muted">Maks <?= number_format($cCharLim) ?> karakter · <?= $cMaxImgs ?> gambar</span>
                    <span class="text-muted fw-semibold" id="composeCharCount">0 / <?= number_format($cCharLim) ?></span>
                </div>
                <div id="composeThreadParts" class="d-flex flex-column gap-2 mb-2"></div>
                <div class="mb-2" id="composeAttachments">
                    <input type="file" name="post_images[]" class="form-control form-control-sm border-0 bg-light" accept="image/jpeg,image/png,image/gif,image/webp" <?= $cMaxImgs > 1 ? 'multiple' : '' ?> style="display:none;" id="composeImageInput" onchange="previewSelectedPostImages(this, 'composeImageName', <?= $cMaxImgs ?>)">
                    <div class="small text-muted mb-1" id="composeImageName"></div>
                    <input type="hidden" name="image_url" id="composeImageUrl" value="">
                    <input type="hidden" name="place_slug" id="composePlaceSlug" value="">
                    <input type="hidden" name="sticker_path" id="composeStickerPath" value="">
                    <div id="composePlacePreview" style="display:none;"></div>
                    <div id="composePollPreview" style="display:none;"></div>
                    <div id="composeStickerPreview" class="mt-2 position-relative d-none"></div>
                    <div id="composeImagePreview" style="display:none;" class="mt-2 position-relative d-inline-block">
                        <img src="" class="rounded-3 border" style="max-height:150px;object-fit:cover;">
                        <button type="button" class="btn btn-sm btn-dark position-absolute top-0 end-0 m-1 rounded-circle" onclick="removeComposeImage()" style="width:24px;height:24px;font-size:12px;line-height:1;">&times;</button>
                    </div>
                </div>
                <?php if (!empty($composePerks['allow_schedule'])): ?>
                <div class="mb-2 d-flex align-items-center gap-2 flex-wrap">
                    <label class="small fw-semibold text-muted mb-0" for="composeScheduledAt"><i class="bi bi-clock me-1"></i>Jadwalkan:</label>
                    <input type="datetime-local" name="scheduled_at" id="composeScheduledAt" class="form-control form-control-sm rounded-3" style="max-width:220px;">
                </div>
                <?php endif; ?>
                <div class="d-flex justify-content-between align-items-center border-top pt-2 flex-wrap gap-2">
                    <div class="d-flex gap-1 align-items-center">
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-circle compose-tool-btn" onclick="document.getElementById('composeImageInput').click()" title="Add Image (maks <?= $cMaxImgs ?>)" style="width:36px;height:36px;"><i class="bi bi-image"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-circle compose-tool-btn" onclick="attachStickerToPostForm('composeStickerPreview','composeStickerPath')" title="Tambah Stiker" style="width:36px;height:36px;"><i class="bi bi-gem"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-circle compose-tool-btn" onclick="openPollModal('composeForm')" title="Add Poll" style="width:36px;height:36px;"><i class="bi bi-bar-chart-fill"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-circle compose-tool-btn" onclick="openPlacePickerModal('composeForm')" title="Share Lokasi Makan" style="width:36px;height:36px;"><i class="bi bi-geo-alt-fill"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-2 ms-1" onclick="addThreadPartRow('composeThreadParts', <?= $cThreadMax ?>, <?= $cCharLim ?>)" style="font-size:.75rem;"><i class="bi bi-plus-lg"></i> Utas (<?= $cThreadMax === 0 ? 'Unlim' : ('maks ' . $cThreadMax) ?>)</button>
                    </div>
                    <div class="d-flex gap-2">
                        <?php if ((int)($composePerks['draft_limit'] ?? 0) !== 0): ?>
                        <button type="submit" name="save_draft" value="1" class="btn btn-outline-secondary btn-sm rounded-pill px-3 fw-semibold">Simpan Draft</button>
                        <?php endif; ?>
                        <button name="create_post" class="btn btn-primary rounded-pill px-4 fw-bold shadow-sm">Post</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="story-container" id="storyContainer">
    <div class="story-circle" onclick="<?= isset($_SESSION['user_id']) ? "new bootstrap.Modal(document.getElementById('addStory')).show()" : "showAuthModal()" ?>">
        <div class="story-ring d-flex align-items-center justify-content-center bg-light"><i class="bi bi-plus-lg text-dark"></i></div>
        <span class="small">Story</span>
    </div>
    <?php if (count($storyList) > 0):
        for ($si = 0; $si < min(count($storyList), 5); $si++): ?>
    <div class="story-circle skel-story">
        <div class="skel skel-story-ring"></div>
        <div class="skel skel-line" style="width:44px;height:9px;margin:6px auto 0;"></div>
    </div>
    <?php endfor;
        foreach ($storyList as $s):
        $rawStory = $s['image_url'] ?? '';
        $storyUrl = $rawStory;
        if (!preg_match('~^https?://|^//|^/~', $storyUrl)) {
            $storyUrl = $root_path . ltrim($storyUrl, '/');
        }
    ?>
    <div class="story-circle story-real" onclick="openStory('<?= htmlspecialchars($storyUrl) ?>','<?= htmlspecialchars($s['username']) ?>')">
        <div class="story-ring"><img src="<?= htmlspecialchars($storyUrl) ?>" loading="lazy"></div>
        <span class="small text-truncate d-block">@<?= htmlspecialchars($s['username']) ?></span>
    </div>
    <?php endforeach;
    endif; ?>
</div>

<div id="feed-container">
<?php
publishDueScheduledPosts($db);

$viewerId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
$viewerPerks = $viewerId > 0 ? getUserTierPerks($db, $viewerId) : ['ad_free' => false];

// Check if spam filter is enabled for current user
$spam_filter_enabled = false;
if ($viewerId > 0) {
    $sfStmt = $db->prepare('SELECT spam_filter FROM users WHERE id = :id LIMIT 1');
    $sfStmt->bindValue(':id', $viewerId, SQLITE3_INTEGER);
    $sfRow = $sfStmt->execute()->fetchArray(SQLITE3_NUM);
    $spam_filter_enabled = $sfRow && (int)$sfRow[0] === 1;
}

// Refresh homepage randomization
$refresh = isset($_GET['refresh']);
$order_by = $refresh ? 'RANDOM()' : 'posts.created_at DESC';

if ($spam_filter_enabled) {
    // Filter out repeated spam - exclude posts with same content from different users within last 24 hours
    $sql = "
        SELECT posts.*, users.username, users.role, users.avatar_url, users.is_premium, COALESCE(users.ql_level, 1) as ql_level, COALESCE(users.mood_text, '') as mood_text
        FROM posts 
        JOIN users ON posts.user_id = users.id 
        WHERE COALESCE(posts.status, 'published') = 'published' AND posts.thread_parent_id IS NULL
        AND posts.created_at >= datetime('now', '-24 hours')
        AND posts.content NOT IN (
            SELECT p2.content FROM posts p2 
            WHERE p2.created_at >= datetime('now', '-24 hours') 
            GROUP BY p2.content 
            HAVING COUNT(DISTINCT p2.user_id) > 1
        )
        UNION ALL
        SELECT posts.*, users.username, users.role, users.avatar_url, users.is_premium, COALESCE(users.ql_level, 1) as ql_level, COALESCE(users.mood_text, '') as mood_text
        FROM posts 
        JOIN users ON posts.user_id = users.id 
        WHERE COALESCE(posts.status, 'published') = 'published' AND posts.thread_parent_id IS NULL
        AND posts.created_at < datetime('now', '-24 hours')
        ORDER BY $order_by LIMIT 10
    ";
    $ps = $db->query($sql);
} else {
    $sql = "SELECT posts.*, users.username, users.role, users.avatar_url, users.is_premium, COALESCE(users.ql_level, 1) as ql_level, COALESCE(users.mood_text, '') as mood_text FROM posts JOIN users ON posts.user_id=users.id WHERE COALESCE(posts.status, 'published') = 'published' AND posts.thread_parent_id IS NULL ORDER BY $order_by LIMIT 10";
    $ps = $db->query($sql);
}
$feedRows = [];
while ($p = $ps->fetchArray(SQLITE3_ASSOC)) {
    $feedRows[] = $p;
}
$feedRows = filterMutedPosts($db, $viewerId, $feedRows);
recordPostImpressions($db, $feedRows, $viewerId);
$preloadedMeta = preloadPostsMeta(array_map(static fn (array $r): int => (int)$r['id'], $feedRows), $viewerId, $db);
$postIndex = 0;
foreach ($feedRows as $p) {
    $pid = (int)$p['id'];
    echo renderPostHtml($p, $db, $preloadedMeta[$pid] ?? null);
    $postIndex++;
    if ($postIndex % 3 === 0 && empty($viewerPerks['ad_free'])) {
        $adNonce = function_exists('cspNonce') ? ' nonce="' . htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') . '"' : '';
        echo '<ins style="width: 0px;height:0px" data-width="0" data-height="0" class="e2c71e8a205" data-domain="//data527.click" data-affquery="/757f29800222a190ebe2/2c71e8a205/?placementName=Postquily"><script' . $adNonce . ' src="//data527.click/js/responsive.js" async></script></ins>';
    }
}
?>
</div>

<div id="loading-trigger" class="text-center py-5"></div>

<?php require 'includes/footer.php'; ?>
