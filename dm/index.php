<?php
$root_path = '../'; $api_path = '../api/'; $home_url = '../index.php';
$current_page = 'dm'; $page_title = 'Messages';
require '../includes/config.php';
require '../includes/functions.php';
require '../includes/auth_handler.php';
require '../includes/stiker_config.php';

if (!isset($_SESSION['user_id'])) { header('Location: ../index.php'); exit; }
$uid = (int)$_SESSION['user_id'];

$krStmt = $db->prepare('SELECT is_kids_restricted FROM users WHERE id = :id LIMIT 1');
$krStmt->bindValue(':id', $uid, SQLITE3_INTEGER);
$krRow = $krStmt->execute()->fetchArray(SQLITE3_NUM);
$kids_restricted = $krRow ? (int)$krRow[0] : 0;
if ($kids_restricted) {
    require '../includes/header.php';
    echo '<div class="d-flex flex-column align-items-center justify-content-center text-center py-5" style="min-height:60vh;">';
    echo '<img src="../logo-kids.png" alt="Kids" style="width:80px;height:80px;margin-bottom:1rem;">';
    echo '<h5 class="fw-bold text-dark">KIDS Group Restriction</h5>';
    echo '<p class="text-muted mb-4">DM feature is not available for KIDS group accounts.</p>';
    echo '<a href="../index.php" class="btn btn-primary rounded-pill px-4 fw-bold">Back to Home</a>';
    echo '</div>';
    require '../includes/footer.php';
    exit;
}

$dmPerks = getUserTierPerks($db, $uid);
$is_premium = isPremiumUser($db, $uid);
$dmStickerLimit = (int)$dmPerks['sticker_monthly_limit'];
$dmStickerUsed = getMonthlyStickerUsage($stiker_db, $uid);
$dmWithQS = isset($_GET['with']) && $_GET['with'] !== '' ? ('with=' . urlencode((string)$_GET['with'])) : '';

// Upload sticker (available for all tiers within monthly quota)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_sticker'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token');
    }
    $name = trim($_POST['sticker_name'] ?? 'My Sticker');
    $uploadResult = uploadSticker($stiker_db, $_FILES['sticker_file'], $uid, $name, $dmStickerLimit);
    $redirParts = [];
    if ($dmWithQS !== '') $redirParts[] = $dmWithQS;
    if (!$uploadResult['success']) {
        $redirParts[] = 'dm_err=' . urlencode($uploadResult['error']);
    }
    header('Location: index.php' . ($redirParts ? ('?' . implode('&', $redirParts)) : '')); exit;
}

// Delete sticker
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_sticker'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token');
    }
    $sticker_id = (int)$_POST['sticker_id'];
    deleteSticker($stiker_db, $sticker_id, $uid);
    header('Location: index.php' . ($dmWithQS !== '' ? ('?' . $dmWithQS) : '')); exit;
}

$dmLang = getEffectiveLanguage($db);

function buildDmItemPayload(array $msg, int $uid, string $rootPath): array {
    $content = (string)($msg['content'] ?? '');
    $sticker_match = null;
    $is_sticker = preg_match('/\[STICKER:(.+?)\]/', $content, $sticker_match);
    $image_match = null;
    $is_image = preg_match('/\[IMAGE:(.+?)\]/', $content, $image_match);

    $caption = $content;
    if ($is_sticker) $caption = str_replace($sticker_match[0], '', $caption);
    if ($is_image) $caption = str_replace($image_match[0], '', $caption);
    $caption = trim($caption);

    $stickerUrl = '';
    if ($is_sticker) {
        $stickerUrl = $sticker_match[1];
        if (!preg_match('~^https?://|^//|^/~', $stickerUrl)) {
            $stickerUrl = $rootPath . ltrim($stickerUrl, '/');
        }
    }

    $imageUrl = '';
    if ($is_image) {
        $imageUrl = $image_match[1];
        if (!preg_match('~^https?://|^//|^/~', $imageUrl)) {
            $imageUrl = $rootPath . ltrim($imageUrl, '/');
        }
    }

    $is_ping = (!$is_sticker && !$is_image && strcasecmp($caption, '!ping') === 0);

    return [
        'id' => (int)$msg['id'],
        'is_mine' => ((int)$msg['sender_id'] === $uid),
        'sender_seen' => !empty($msg['sender_seen']),
        'sender_name' => (string)($msg['sender_name'] ?? ''),
        'sender_avatar' => (string)($msg['sender_avatar'] ?? ''),
        'sticker_url' => $stickerUrl,
        'image_url' => $imageUrl,
        'is_ping' => $is_ping,
        'caption' => $caption !== '' ? html_entity_decode($caption, ENT_QUOTES, 'UTF-8') : ((!$is_sticker && !$is_image) ? html_entity_decode($content, ENT_QUOTES, 'UTF-8') : ''),
        'time_str' => formatLocalTime((string)$msg['created_at'], 'H:i'),
    ];
}

function markDmConversationRead(SQLite3 $db, int $senderId, int $receiverId, array $receiverPerks): void {
    $uStmt = $db->prepare('SELECT COALESCE(hide_read_receipt, 0) FROM users WHERE id = :id');
    $uStmt->bindValue(':id', $receiverId, SQLITE3_INTEGER);
    $hidePref = (int)($uStmt->execute()?->fetchArray(SQLITE3_NUM)[0] ?? 0);
    $hideReceipt = !empty($receiverPerks['allow_hide_read_receipt']) && $hidePref === 1;

    if ($hideReceipt) {
        $stmt = $db->prepare('UPDATE messages SET is_read=1 WHERE sender_id=:s AND receiver_id=:r');
    } else {
        $stmt = $db->prepare('UPDATE messages SET is_read=1, sender_seen=1 WHERE sender_id=:s AND receiver_id=:r');
    }
    $stmt->bindValue(':s', $senderId, SQLITE3_INTEGER);
    $stmt->bindValue(':r', $receiverId, SQLITE3_INTEGER);
    $stmt->execute();
}

// Fetch new messages for active conversation
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['fetch_since']) && isset($_GET['with'])) {
    header('Content-Type: application/json; charset=utf-8');
    $sinceId = max(0, (int)$_GET['fetch_since']);
    $wStmt = $db->prepare('SELECT id FROM users WHERE username=:u');
    $wStmt->bindValue(':u', (string)$_GET['with']);
    $wRow = $wStmt->execute()->fetchArray(SQLITE3_ASSOC);
    $items = [];
    if ($wRow) {
        $wid = (int)$wRow['id'];
        markDmConversationRead($db, $wid, $uid, $dmPerks);
        $mStmt = $db->prepare("SELECT m.*, u.username as sender_name, u.avatar_url as sender_avatar FROM messages m JOIN users u ON m.sender_id=u.id WHERE ((m.sender_id=:uid AND m.receiver_id=:wid) OR (m.sender_id=:wid2 AND m.receiver_id=:uid2)) AND m.id > :since ORDER BY m.id ASC LIMIT 100");
        $mStmt->bindValue(':uid', $uid, SQLITE3_INTEGER);
        $mStmt->bindValue(':wid', $wid, SQLITE3_INTEGER);
        $mStmt->bindValue(':wid2', $wid, SQLITE3_INTEGER);
        $mStmt->bindValue(':uid2', $uid, SQLITE3_INTEGER);
        $mStmt->bindValue(':since', $sinceId, SQLITE3_INTEGER);
        $mRes = $mStmt->execute();
        while ($row = $mRes->fetchArray(SQLITE3_ASSOC)) {
            $items[] = buildDmItemPayload($row, $uid, $root_path);
        }
    }
    echo json_encode(['success' => true, 'items' => $items]);
    exit;
}

// Send message
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['send_dm']) || isset($_POST['ajax_dm']))) {
    $isAjax = isset($_POST['ajax_dm']) && $_POST['ajax_dm'] === '1';
    $sendDmJsonErr = function (string $msg, int $status = 400) use ($isAjax) {
        if ($isAjax) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => $msg]);
            exit;
        }
        header('Location: index.php?with=' . urlencode($_GET['with'] ?? '') . '&dm_err=' . urlencode($msg));
        exit;
    };

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $sendDmJsonErr($dmLang === 'en' ? 'Invalid session, please reload the page.' : 'Sesi tidak valid, silakan muat ulang halaman.', 403);
    }
    if ($kids_restricted) {
        $sendDmJsonErr('DM feature is not available for KIDS group accounts.', 403);
    }

    $nowTs = microtime(true);
    if (isset($_SESSION['last_dm_ts']) && ($nowTs - (float)$_SESSION['last_dm_ts']) < $dmPerks['server_cooldown_sec']) {
        $waitSec = $dmPerks['post_cooldown_ms'] > 0 ? 4 : 3;
        $sendDmJsonErr($dmLang === 'en' ? "Please wait {$waitSec} seconds before sending again." : "Tunggu jeda {$waitSec} detik sebelum mengirim pesan berikutnya.", 429);
    }

    $receiver_id = (int)($_POST['receiver_id'] ?? 0);
    $content = trim((string)($_POST['content'] ?? ''));
    $sticker_path = trim((string)($_POST['sticker_path'] ?? ''));

    // Handle single image upload (max 1 MB)
    $image_path = '';
    if (isset($_FILES['dm_image'])) {
        if (is_array($_FILES['dm_image']['name'])) {
            $sendDmJsonErr($dmLang === 'en' ? 'You can only send 1 image per message.' : 'Hanya boleh mengirim 1 gambar per pesan.');
        }
        $imgErr = $_FILES['dm_image']['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($imgErr !== UPLOAD_ERR_NO_FILE) {
            $maxBytes = 1024 * 1024;
            if ($imgErr === UPLOAD_ERR_INI_SIZE || $imgErr === UPLOAD_ERR_FORM_SIZE || ((int)($_FILES['dm_image']['size'] ?? 0) > $maxBytes)) {
                $sendDmJsonErr($dmLang === 'en' ? 'Maximum image size is 1 MB.' : 'Ukuran gambar maksimal 1 MB.');
            }
            $allowGif = !empty($dmPerks['allow_gif_dm']);
            $uploadResult = handleImageUpload($_FILES['dm_image'], $allowGif, $maxBytes, [
                'sub_dir'        => 'dm',
                'date_partition' => true,
                'target_webp_p'  => (int)$dmPerks['dm_webp_p'],
            ]);
            if ($uploadResult['success']) {
                $image_path = $uploadResult['path'];
            } else {
                $sendDmJsonErr($uploadResult['error']);
            }
        }
    }

    if ($receiver_id <= 0 || $receiver_id === $uid) {
        $sendDmJsonErr($dmLang === 'en' ? 'Invalid recipient.' : 'Penerima tidak valid.');
    }
    if (function_exists('canUserReceiveDmFrom')) {
        $dmPrivacyCheck = canUserReceiveDmFrom($db, $receiver_id, $uid);
        if (empty($dmPrivacyCheck['allowed'])) {
            $sendDmJsonErr($dmPrivacyCheck['error'] ?? ($dmLang === 'en' ? 'Recipient only accepts DMs from mutual followers.' : 'Akun ini hanya menerima DM dari akun yang saling follow (mutual).'), 403);
        }
    }
    if ($content === '' && $sticker_path === '' && $image_path === '') {
        $sendDmJsonErr($dmLang === 'en' ? 'Write a message or choose 1 image first.' : 'Tulis pesan atau pilih 1 gambar terlebih dahulu.');
    }

    // Strip script tags and dangerous HTML
    $content = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $content);
    $content = preg_replace('/<iframe\b[^>]*>(.*?)<\/iframe>/is', '', $content);
    $content = preg_replace('/on\w+\s*=\s*["\'].*?["\']/is', '', $content);

    // If sending sticker
    if (!empty($sticker_path)) {
        if (empty($dmPerks['allow_sticker_dm'])) {
            $sendDmJsonErr($dmLang === 'en' ? 'DM stickers require Basic membership or higher.' : 'Kirim stiker di DM tersedia mulai paket Basic.', 403);
        }
        if (!userOwnsSticker($stiker_db, $uid, $sticker_path)) {
            $sendDmJsonErr($dmLang === 'en' ? 'Invalid sticker.' : 'Stiker tidak valid.', 403);
        }
        $sticker_path = ltrim($sticker_path, '/');
        $captionClean = ($content === '[Sticker]') ? '' : $content;
        $content = '[STICKER:' . htmlspecialchars($sticker_path, ENT_QUOTES, 'UTF-8') . '] ' . htmlspecialchars($captionClean, ENT_QUOTES, 'UTF-8');
    } elseif (!empty($image_path)) {
        $content = '[IMAGE:' . htmlspecialchars($image_path, ENT_QUOTES, 'UTF-8') . '] ' . htmlspecialchars($content, ENT_QUOTES, 'UTF-8');
    } else {
        $content = htmlspecialchars($content, ENT_QUOTES, 'UTF-8');
    }

    $content = trim($content);
    $isPing = (strcasecmp($content, '!ping') === 0 && empty($sticker_path) && empty($image_path));
    if ($isPing) {
        $content = '!ping';
    }

    $stmt = $db->prepare('INSERT INTO messages (sender_id, receiver_id, content) VALUES (:s,:r,:c)');
    $stmt->bindValue(':s', $uid, SQLITE3_INTEGER);
    $stmt->bindValue(':r', $receiver_id, SQLITE3_INTEGER);
    $stmt->bindValue(':c', $content);
    $stmt->execute();
    $newMsgId = (int)$db->lastInsertRowID();
    $_SESSION['last_dm_ts'] = $nowTs;
    if (function_exists('recordUserQlAction')) {
        recordUserQlAction($db, $uid, 'dm');
    }

    $newPingId = null;
    if ($isPing) {
        $pStmt = $db->prepare('INSERT INTO dm_pings (sender_id, receiver_id, status) VALUES (:s, :r, "ringing")');
        $pStmt->bindValue(':s', $uid, SQLITE3_INTEGER);
        $pStmt->bindValue(':r', $receiver_id, SQLITE3_INTEGER);
        $pStmt->execute();
        $newPingId = (int)$db->lastInsertRowID();
    }

    // Notify receiver
    $stmt2 = $db->prepare('SELECT username FROM users WHERE id=:id');
    $stmt2->bindValue(':id', $uid, SQLITE3_INTEGER);
    $ru = $stmt2->execute()->fetchArray(SQLITE3_ASSOC);

    $notif_msg = "@{$ru['username']} sent you a message.";
    if ($image_path) $notif_msg = "@{$ru['username']} sent you an image.";
    if ($sticker_path) $notif_msg = "@{$ru['username']} sent you a sticker.";
    if ($isPing) $notif_msg = "@{$ru['username']} memanggil Anda (Ping!)";

    sendNotification($db, $receiver_id, $uid, $isPing ? 'ping' : 'dm', $notif_msg, "../dm/?with={$ru['username']}");

    if ($isAjax) {
        $rowStmt = $db->prepare('SELECT m.*, u.username as sender_name, u.avatar_url as sender_avatar FROM messages m JOIN users u ON m.sender_id=u.id WHERE m.id=:id');
        $rowStmt->bindValue(':id', $newMsgId, SQLITE3_INTEGER);
        $newRow = $rowStmt->execute()->fetchArray(SQLITE3_ASSOC);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => true,
            'item' => buildDmItemPayload($newRow, $uid, $root_path),
            'is_ping' => $isPing,
            'ping_id' => $newPingId
        ]);
        exit;
    }

    header('Location: index.php?with=' . urlencode($_GET['with'] ?? ''));
    exit;
}

$dmAllowSticker = !empty($dmPerks['allow_sticker_dm']);
$dmAllowGif = !empty($dmPerks['allow_gif_dm']);
// Get user stickers (only loaded into DM panel when DM stickers enabled)
$user_stickers = $dmAllowSticker ? getUserStickers($stiker_db, $uid) : [];

// Mark messages as read
$with_user = null;
$rawWithParam = ltrim(trim((string)($_GET['with'] ?? '')), '@');
if ($rawWithParam !== '') {
    $stmt = $db->prepare('SELECT * FROM users WHERE username=:u');
    $stmt->bindValue(':u', $rawWithParam);
    $with_user = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    if ($with_user) {
        $wid = (int)$with_user['id'];
        markDmConversationRead($db, $wid, $uid, $dmPerks);
    }
}

// Get conversation list
$convoStmt = $db->prepare("
    SELECT DISTINCT
        CASE WHEN sender_id = :uid THEN receiver_id ELSE sender_id END as partner_id
    FROM messages
    WHERE sender_id = :uid OR receiver_id = :uid
    ORDER BY (SELECT created_at FROM messages m2 WHERE (m2.sender_id = :uid AND m2.receiver_id = partner_id) OR (m2.sender_id = partner_id AND m2.receiver_id = :uid) ORDER BY created_at DESC LIMIT 1) DESC
");
$convoStmt->bindValue(':uid', $uid, SQLITE3_INTEGER);
$convos = $convoStmt->execute();

require '../includes/header.php';
?>

<style>
/* DM responsive layout — modern & elegant */
:root{--dm-bg:#FBFCFD;--dm-panel:#ffffff;--dm-border:#e6e9ed;--accent:#1f2937;--muted:#6b7280;--me-bg:#0d6efd;--other-bg:#f1f5f9}
.dm-container { height: calc(100vh - 64px); height: calc(100dvh - 64px); min-height: 0; display:flex; gap:0; background:var(--dm-bg); max-width:600px; margin:0 auto; }
.dm-container .convo-list { width:240px; min-width:190px; height:100%; overflow-y:auto; overscroll-behavior:contain; -webkit-overflow-scrolling:touch; border-right: 1px solid var(--dm-border); background:linear-gradient(180deg, rgba(255,255,255,0.6), rgba(255,255,255,0.9)); }
.dm-container .dm-item { display:flex; gap:10px; align-items:center; padding:12px 14px; text-decoration:none; color:inherit; border-bottom:1px solid rgba(0,0,0,0.03); transition:background-color .12s ease; }
.dm-container .dm-item:hover{background:#f8fafc}
.dm-container .dm-item .flex-grow-1 { min-width:0; }
.dm-container .chat-area { display:flex; flex-direction:column; flex:1 1 auto; height:100%; min-height:0; min-width:0; background:var(--dm-bg); }

/* Chat window scrolls internally */
#chatWindow { flex:1 1 auto; min-height:0; overflow-y:auto; overscroll-behavior:contain; -webkit-overflow-scrolling:touch; padding:18px; background:transparent; gap:8px; display:flex; flex-direction:column; }

.chat-bubble{max-width:76%; padding:10px 12px; border-radius:14px; box-shadow:0 1px 0 rgba(16,24,40,0.02); contain:layout style;}
.chat-me{background:linear-gradient(180deg,var(--me-bg),#1152d4); color:#fff; border-bottom-right-radius:6px;}
.chat-other{background:var(--other-bg); color:var(--accent); border-bottom-left-radius:6px;}
.chat-bubble .meta{font-size:.68rem;font-weight:700;opacity:.8;margin-bottom:4px}
.chat-bubble .time{font-size:.65rem;opacity:.6;text-align:right;margin-top:6px}

.convo-list .badge{min-width:24px}

form.d-flex .form-control{border-radius:999px; padding:10px 14px; box-shadow:none}
.send-btn{border-radius:999px;padding:8px 14px}
.emoji-picker-toggle,.sticker-picker-toggle{cursor:pointer;font-size:1.2rem;color:#666;transition:color .14s ease,transform .14s ease}
.emoji-picker-toggle:hover,.sticker-picker-toggle:hover{color:#0d6efd}
.emoji-grid{display:grid;grid-template-columns:repeat(8,1fr);gap:4px;max-height:180px;overflow-y:auto;overscroll-behavior:contain;padding:8px;background:#fff;border-radius:12px;}
.emoji-item{font-size:1.4rem;cursor:pointer;padding:4px;border-radius:6px;transition:transform .12s ease,background-color .12s ease}
.emoji-item:hover{background:#f0f0f0;transform:scale(1.12)}
#emojiPanel{position:absolute;bottom:70px;left:10px;z-index:100;box-shadow:0 8px 28px rgba(0,0,0,0.14);border-radius:14px;opacity:0;visibility:hidden;pointer-events:none;transform:translate3d(0,8px,0) scale(.97);transform-origin:bottom left;transition:opacity .18s cubic-bezier(.22,1,.36,1),transform .18s cubic-bezier(.22,1,.36,1),visibility .18s;contain:layout style paint;will-change:transform,opacity}
#emojiPanel.is-open{opacity:1;visibility:visible;pointer-events:auto;transform:translate3d(0,0,0) scale(1)}
.sticker-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;max-height:200px;overflow-y:auto}
.sticker-item{width:60px;height:60px;object-fit:contain;border-radius:8px;cursor:pointer;border:2px solid transparent;transition:transform .14s ease,border-color .14s ease}
.sticker-item:hover{border-color:#0d6efd;transform:scale(1.05)}
.sticker-item.selected{border-color:#0d6efd;background:#e8f4ff}
.sticker-bubble{padding:5px!important}
.sticker-bubble img{max-width:150px;max-height:150px}
.dm-img-thumb{pointer-events:auto!important;cursor:zoom-in}
.chat-pending-row{display:flex;flex-direction:column;align-items:flex-end;margin-bottom:.35rem}
.chat-pending-timer-pill{display:inline-flex;align-items:center;gap:6px;background:rgba(255,255,255,.96);border:1px solid rgba(15,23,42,.12);border-radius:999px;padding:4px 6px;margin-bottom:6px;box-shadow:0 4px 12px rgba(0,0,0,.06);position:relative;overflow:hidden;animation:pqTimerFadeIn .26s cubic-bezier(.22,1,.36,1) forwards}
.chat-pending-timer-pill.is-fading-out{animation:pqTimerFadeOut .26s cubic-bezier(.4,0,1,1) forwards}
.pq-black-clock{width:22px;height:22px;border-radius:50%;background:#111111;color:#fff;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0}
.pq-black-clock svg{width:15px;height:15px;display:block}
.pq-black-clock .pq-clock-hand{transform-origin:12px 12px;animation:pqClockSpin 1s linear infinite}
.pq-black-clock .pq-clock-sweep{transform-origin:12px 12px;animation:pqClockSpin 3s linear infinite reverse}
.pq-count-wrap{display:inline-flex;align-items:center;justify-content:center;min-width:18px;height:20px;border-radius:999px;background:#111;color:#fff;font-size:.75rem;font-weight:800;padding:0 6px;overflow:hidden}
.pq-count-digit{display:inline-block;animation:pqDigitFadeCycle .96s cubic-bezier(.22,1,.36,1) forwards}
.pq-timer-progress{position:absolute;left:0;bottom:0;height:2px;width:100%;background:#111;transform-origin:left center;animation:pqTimerBarShrink 3s linear forwards}
.chat-bubble.chat-bubble-pending{opacity:.45;transform:translate3d(0,0,0) scale(.985);border:1.5px dashed rgba(255,255,255,.45);transition:opacity .35s cubic-bezier(.22,1,.36,1),transform .35s cubic-bezier(.22,1,.36,1)}
.chat-bubble.chat-bubble-settled{opacity:1;transform:translate3d(0,0,0) scale(1);transition:opacity .35s cubic-bezier(.22,1,.36,1),transform .35s cubic-bezier(.22,1,.36,1);animation:pqBubbleSettle .32s cubic-bezier(.22,1,.36,1)}
@keyframes pqTimerFadeIn{from{opacity:0;transform:translate3d(0,6px,0) scale(.92)}to{opacity:1;transform:translate3d(0,0,0) scale(1)}}
@keyframes pqTimerFadeOut{from{opacity:1;transform:translate3d(0,0,0) scale(1)}to{opacity:0;transform:translate3d(0,-6px,0) scale(.9)}}
@keyframes pqClockSpin{from{transform:rotate(0deg)}to{transform:rotate(360deg)}}
@keyframes pqDigitFadeCycle{0%{opacity:0;transform:translate3d(0,-7px,0) scale(1.25)}20%{opacity:1;transform:translate3d(0,0,0) scale(1)}78%{opacity:1;transform:translate3d(0,0,0) scale(1)}100%{opacity:0;transform:translate3d(0,7px,0) scale(.8)}}
@keyframes pqTimerBarShrink{from{transform:scaleX(1)}to{transform:scaleX(0)}}
@keyframes pqBubbleSettle{0%{transform:scale(.985)}55%{transform:scale(1.015)}100%{transform:scale(1)}}

@media (max-width: 767.98px) {
    .dm-container { flex-direction: column; height: calc(100vh - 64px); height: calc(100dvh - 64px); min-height: 0; }
    .dm-container .convo-list { width:100%; border-right:0; max-height:none; flex:1 1 auto; overflow-y:auto; }
    .dm-container .chat-area { display:none; width:100%; flex:1 1 auto; min-height:0; height:100%; }
    .dm-container.show-chat .convo-list { display:none; }
    .dm-container.show-chat .chat-area { display:flex; }
    .dm-container.show-chat #chatWindow { flex:1 1 auto; min-height:0; max-height:none; }
}
@media (max-width: 576px) {
    .dm-container { height: calc(100vh - 162px); height: calc(100dvh - 162px); }
}
</style>

<div class="d-flex dm-container <?= $with_user ? 'show-chat' : '' ?>">

        <!-- Conversation list -->
        <div class="convo-list border-right">
        <div class="p-3 border-bottom d-flex flex-column gap-2">
            <span class="fw-bold">Conversations</span>
            <form method="GET" action="index.php" class="d-flex gap-1">
                <input type="text" name="with" class="form-control form-control-sm rounded-pill bg-light border-0 px-3" placeholder="Cari @username..." required>
                <button type="submit" class="btn btn-dark btn-sm rounded-pill px-3">Chat</button>
            </form>
        </div>
        <?php
        $any_convos = false;
        while ($c = $convos->fetchArray(SQLITE3_ASSOC)):
            $pid = (int)$c['partner_id'];
            $stmt = $db->prepare('SELECT * FROM users WHERE id=:id');
            $stmt->bindValue(':id', $pid, SQLITE3_INTEGER);
            $partner = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
            if (!$partner) continue;
            $any_convos = true;
            $unreadStmt = $db->prepare('SELECT COUNT(*) FROM messages WHERE sender_id = :pid AND receiver_id = :uid AND is_read = 0');
            $unreadStmt->bindValue(':pid', $pid, SQLITE3_INTEGER);
            $unreadStmt->bindValue(':uid', $uid, SQLITE3_INTEGER);
            $unread = (int)$unreadStmt->execute()->fetchArray(SQLITE3_NUM)[0];

            $lastStmt = $db->prepare('SELECT content FROM messages WHERE (sender_id = :uid AND receiver_id = :pid) OR (sender_id = :pid AND receiver_id = :uid) ORDER BY created_at DESC, id DESC LIMIT 1');
            $lastStmt->bindValue(':uid', $uid, SQLITE3_INTEGER);
            $lastStmt->bindValue(':pid', $pid, SQLITE3_INTEGER);
            $lastRow = $lastStmt->execute()->fetchArray(SQLITE3_NUM);
            $lastMsgRaw = $lastRow ? (string)($lastRow[0] ?? '') : '';
            if (preg_match('/\[STICKER:.+?\]/', $lastMsgRaw)) {
                $cap = trim(htmlspecialchars_decode((string)preg_replace('/\[STICKER:.+?\]/', '', $lastMsgRaw), ENT_QUOTES));
                $lastMsgPreview = ($dmLang === 'en' ? 'Sent a sticker' : 'Mengirim stiker') . ($cap !== '' ? ': ' . $cap : '');
            } elseif (preg_match('/\[IMAGE:.+?\]/', $lastMsgRaw)) {
                $cap = trim(htmlspecialchars_decode((string)preg_replace('/\[IMAGE:.+?\]/', '', $lastMsgRaw), ENT_QUOTES));
                $lastMsgPreview = ($dmLang === 'en' ? 'Sent a photo' : 'Mengirim gambar') . ($cap !== '' ? ': ' . $cap : '');
            } else {
                $lastMsgPreview = htmlspecialchars_decode($lastMsgRaw, ENT_QUOTES);
            }
            $lastMsgShort = function_exists('mb_strimwidth')
                ? mb_strimwidth($lastMsgPreview, 0, 44, '...', 'UTF-8')
                : (strlen($lastMsgPreview) > 44 ? substr($lastMsgPreview, 0, 41) . '...' : $lastMsgPreview);
            $isActive = $with_user && $with_user['id'] == $pid;
        ?>
        <a href="index.php?with=<?= urlencode($partner['username']) ?>" class="dm-item <?= $unread > 0 ? 'unread-dm' : '' ?>" style="<?= $isActive ? 'background:var(--light-bg);' : '' ?>">
            <?= getAvatarHtml($partner['username'], $partner['avatar_url'] ?? '', 42) ?>
            <div class="flex-grow-1 min-width-0">
                <div class="fw-bold d-inline-flex align-items-center gap-1 flex-wrap" style="font-size:.88rem;"><span>@<?= htmlspecialchars($partner['username']) ?></span><?= getAdminCheckmarkHtml($partner['role'] ?? 'user', 14, (int)($partner['ql_level'] ?? 1)) ?></div>
                <div class="text-muted text-truncate" style="font-size:.75rem;"><?= htmlspecialchars($lastMsgShort) ?></div>
            </div>
            <?php if ($unread > 0): ?><span class="badge bg-dark rounded-pill"><?= $unread ?></span><?php endif; ?>
        </a>
        <?php endwhile;
        if (!$any_convos): ?>
        <div class="p-4 text-center text-muted small">No conversations yet.</div>
        <?php endif; ?>
    </div>

    <!-- Chat window -->
    <?php if ($with_user):
        $wid = (int)$with_user['id'];
        $msgStmt = $db->prepare('SELECT m.*, u.username as sender_name, u.avatar_url as sender_avatar FROM messages m JOIN users u ON m.sender_id = u.id WHERE (sender_id = :uid AND receiver_id = :wid) OR (sender_id = :wid AND receiver_id = :uid) ORDER BY m.created_at ASC LIMIT 100');
        $msgStmt->bindValue(':uid', $uid, SQLITE3_INTEGER);
        $msgStmt->bindValue(':wid', $wid, SQLITE3_INTEGER);
        $messages = $msgStmt->execute();
    ?>
    <div class="chat-area flex-grow-1 d-flex flex-column">
        <div class="p-3 border-bottom d-flex align-items-center gap-2">
            <a href="index.php" class="btn btn-light d-md-none me-2"><i class="bi bi-arrow-left"></i></a>
            <?= getAvatarHtml($with_user['username'], $with_user['avatar_url'] ?? '', 36) ?>
            <div>
                <a href="../profile/<?= urlencode($with_user['username']) ?>" class="fw-bold text-dark text-decoration-none d-inline-flex align-items-center gap-1 flex-wrap" style="font-size:.9rem;"><span>@<?= htmlspecialchars($with_user['username']) ?></span><?= getAdminCheckmarkHtml($with_user['role'] ?? 'user', 15, (int)($with_user['ql_level'] ?? 1)) ?></a>
            </div>
        </div>
        <?php if (!empty($_GET['dm_err'])): ?>
        <div class="alert alert-warning rounded-4 mx-3 mt-2 mb-0 py-2 px-3 small" role="alert">
            <?= htmlspecialchars((string)$_GET['dm_err']) ?>
        </div>
        <?php endif; ?>
        <?php
        $dmAllowedHere = function_exists('canUserReceiveDmFrom') ? canUserReceiveDmFrom($db, $wid, $uid) : ['allowed' => true];
        if (empty($dmAllowedHere['allowed'])): ?>
        <div class="alert alert-info rounded-4 mx-3 mt-2 mb-0 py-2 px-3 small" role="alert">
            <i class="bi bi-lock me-1"></i><?= htmlspecialchars((string)($dmAllowedHere['error'] ?? 'Akun ini hanya menerima DM dari akun yang saling follow (mutual).')) ?>
        </div>
        <?php endif; ?>
        <div id="chatWindow" class="flex-grow-1 overflow-y-auto d-flex flex-column" style="padding:16px;background:#fafafa;gap:4px;">
            <?php
            $lastDmId = 0;
            while ($msg = $messages->fetchArray(SQLITE3_ASSOC)):
                $lastDmId = max($lastDmId, (int)$msg['id']);
                $is_mine = ($msg['sender_id'] == $uid);
                $content = $msg['content'];
                
                $sticker_match = null;
                $is_sticker = preg_match('/\[STICKER:(.+?)\]/', $content, $sticker_match);
                
                $image_match = null;
                $is_image = preg_match('/\[IMAGE:(.+?)\]/', $content, $image_match);
                
                // Remove the tags from content to get the caption
                $caption = $content;
                if ($is_sticker) $caption = str_replace($sticker_match[0], '', $caption);
                if ($is_image) $caption = str_replace($image_match[0], '', $caption);
                $caption = trim($caption);
            ?>
            <div class="d-flex <?= $is_mine ? 'justify-content-end' : 'justify-content-start' ?> mb-1" data-dm-id="<?= (int)$msg['id'] ?>">
                <div class="chat-bubble <?= $is_mine ? 'chat-me' : 'chat-other' ?> <?= ($is_sticker || $is_image) ? 'sticker-bubble' : '' ?>">
                    <?php if (!$is_mine): ?><div style="font-size:.68rem;font-weight:700;opacity:.7;">@<?= htmlspecialchars($msg['sender_name']) ?></div><?php endif; ?>
                    
                    <?php if ($is_sticker): ?>
                        <?php
                        $stickerUrl = $sticker_match[1];
                        if (!preg_match('~^https?://|^//|^/~', $stickerUrl)) {
                            $stickerUrl = ($root_path ?? '') . ltrim($stickerUrl, '/');
                        }
                        ?>
                        <img src="<?= htmlspecialchars($stickerUrl) ?>" alt="sticker">
                    <?php endif; ?>

                    <?php if ($is_image): ?>
                        <?php
                        $imageUrl = $image_match[1];
                        if (!preg_match('~^https?://|^//|^/~', $imageUrl)) {
                            $imageUrl = ($root_path ?? '') . ltrim($imageUrl, '/');
                        }
                        ?>
                        <a href="<?= htmlspecialchars($imageUrl) ?>" target="_blank">
                            <img src="<?= htmlspecialchars($imageUrl) ?>" alt="image" style="max-width:200px; max-height:200px; border-radius:8px; display:block; margin-bottom:<?= !empty($caption) ? '8px' : '0' ?>;">
                        </a>
                    <?php endif; ?>

                    <?php
                    $is_ping = (!$is_sticker && !$is_image && strcasecmp(trim($content), '!ping') === 0);
                    ?>
                    <?php if ($is_ping): ?>
                        <div style="font-size:.9rem;"><span class="badge bg-warning text-dark me-1"><i class="bi bi-telephone-fill"></i> Ping</span> <strong>!ping</strong></div>
                    <?php elseif (!empty($caption) || (!$is_sticker && !$is_image)): ?>
                        <div style="font-size:.9rem;"><?= !empty($caption) ? $caption : htmlspecialchars($content) ?></div>
                    <?php endif; ?>
                    
                    <div style="font-size:.65rem;opacity:.6;text-align:right; margin-top:4px;"><?= formatLocalTime($msg['created_at'], 'H:i') ?><?= $is_mine ? (!empty($msg['sender_seen']) ? ' <span title="Dibaca" style="color:#60a5fa;font-weight:700;">✓✓</span>' : ' <span title="Terkirim">✓</span>') : '' ?></div>
                </div>
            </div>
            <?php endwhile; ?>
        </div>
        
        <!-- Sticker Upload Modal (GIF Only fallback) -->
        <?php if ($dmAllowSticker): ?>
        <div id="stickerUploadModal" style="display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.5);z-index:9999;align-items:center;justify-content:center;">
            <div class="bg-white rounded-4 p-4" style="width:90%;max-width:400px;box-shadow:0 10px 40px rgba(0,0,0,0.2);">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold mb-0"><i class="bi bi-gem text-warning me-1"></i> Upload Stiker GIF <span class="text-muted fw-normal small">(<?= (int)$dmStickerUsed ?>/<?= (int)$dmStickerLimit ?> bln ini)</span></h6>
                    <button type="button" class="btn-close" onclick="document.getElementById('stickerUploadModal').style.display='none'"></button>
                </div>
                <form method="POST" enctype="multipart/form-data">
                    <?= csrfField() ?>
                    <div class="mb-3">
                        <label class="form-label small text-muted">Pilih File GIF</label>
                        <input type="file" name="sticker_file" class="form-control" accept="image/gif,.gif" required>
                        <div class="form-text small">Maks 1 MB · Khusus GIF (.gif)</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small text-muted">Nama Stiker</label>
                        <input type="text" name="sticker_name" class="form-control" placeholder="Stiker GIF Saya">
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-light rounded-pill flex-grow-1" onclick="document.getElementById('stickerUploadModal').style.display='none'">Batal</button>
                        <button type="submit" name="upload_sticker" class="btn btn-primary rounded-pill flex-grow-1"><i class="bi bi-upload me-1"></i> Upload</button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>
        
        <div class="p-3 border-top bg-white" style="position:relative;">
            <div id="emojiPanel" class="border bg-white">
                <div class="emoji-grid">
                    <span class="emoji-item" onclick="insertEmoji('😀')">😀</span>
                    <span class="emoji-item" onclick="insertEmoji('😃')">😃</span>
                    <span class="emoji-item" onclick="insertEmoji('😄')">😄</span>
                    <span class="emoji-item" onclick="insertEmoji('😁')">😁</span>
                    <span class="emoji-item" onclick="insertEmoji('😅')">😅</span>
                    <span class="emoji-item" onclick="insertEmoji('😂')">😂</span>
                    <span class="emoji-item" onclick="insertEmoji('🤣')">🤣</span>
                    <span class="emoji-item" onclick="insertEmoji('😊')">😊</span>
                    <span class="emoji-item" onclick="insertEmoji('😇')">😇</span>
                    <span class="emoji-item" onclick="insertEmoji('🙂')">🙂</span>
                    <span class="emoji-item" onclick="insertEmoji('😉')">😉</span>
                    <span class="emoji-item" onclick="insertEmoji('😌')">😌</span>
                    <span class="emoji-item" onclick="insertEmoji('😍')">😍</span>
                    <span class="emoji-item" onclick="insertEmoji('🥰')">🥰</span>
                    <span class="emoji-item" onclick="insertEmoji('😘')">😘</span>
                    <span class="emoji-item" onclick="insertEmoji('😋')">😋</span>
                    <span class="emoji-item" onclick="insertEmoji('😛')">😛</span>
                    <span class="emoji-item" onclick="insertEmoji('😜')">😜</span>
                    <span class="emoji-item" onclick="insertEmoji('🤪')">🤪</span>
                    <span class="emoji-item" onclick="insertEmoji('😝')">😝</span>
                    <span class="emoji-item" onclick="insertEmoji('🤗')">🤗</span>
                    <span class="emoji-item" onclick="insertEmoji('🤭')">🤭</span>
                    <span class="emoji-item" onclick="insertEmoji('🤫')">🤫</span>
                    <span class="emoji-item" onclick="insertEmoji('🤔')">🤔</span>
                    <span class="emoji-item" onclick="insertEmoji('🤐')">🤐</span>
                    <span class="emoji-item" onclick="insertEmoji('🤨')">🤨</span>
                    <span class="emoji-item" onclick="insertEmoji('😐')">😐</span>
                    <span class="emoji-item" onclick="insertEmoji('😑')">😑</span>
                    <span class="emoji-item" onclick="insertEmoji('😶')">😶</span>
                    <span class="emoji-item" onclick="insertEmoji('😏')">😏</span>
                    <span class="emoji-item" onclick="insertEmoji('😒')">😒</span>
                    <span class="emoji-item" onclick="insertEmoji('🙄')">🙄</span>
                    <span class="emoji-item" onclick="insertEmoji('😬')">😬</span>
                    <span class="emoji-item" onclick="insertEmoji('🤥')">🤥</span>
                    <span class="emoji-item" onclick="insertEmoji('😔')">😔</span>
                    <span class="emoji-item" onclick="insertEmoji('😷')">😷</span>
                    <span class="emoji-item" onclick="insertEmoji('🤒')">🤒</span>
                    <span class="emoji-item" onclick="insertEmoji('🤕')">🤕</span>
                    <span class="emoji-item" onclick="insertEmoji('🤢')">🤢</span>
                    <span class="emoji-item" onclick="insertEmoji('🤮')">🤮</span>
                    <span class="emoji-item" onclick="insertEmoji('🤧')">🤧</span>
                    <span class="emoji-item" onclick="insertEmoji('🥵')">🥵</span>
                    <span class="emoji-item" onclick="insertEmoji('🥶')">🥶</span>
                    <span class="emoji-item" onclick="insertEmoji('🥴')">🥴</span>
                    <span class="emoji-item" onclick="insertEmoji('😵')">😵</span>
                    <span class="emoji-item" onclick="insertEmoji('🤯')">🤯</span>
                    <span class="emoji-item" onclick="insertEmoji('🤠')">🤠</span>
                    <span class="emoji-item" onclick="insertEmoji('🥳')">🥳</span>
                    <span class="emoji-item" onclick="insertEmoji('🥸')">🥸</span>
                    <span class="emoji-item" onclick="insertEmoji('😎')">😎</span>
                    <span class="emoji-item" onclick="insertEmoji('🤓')">🤓</span>
                    <span class="emoji-item" onclick="insertEmoji('🧐')">🧐</span>
                    <span class="emoji-item" onclick="insertEmoji('😕')">😕</span>
                    <span class="emoji-item" onclick="insertEmoji('😟')">😟</span>
                    <span class="emoji-item" onclick="insertEmoji('🙁')">🙁</span>
                    <span class="emoji-item" onclick="insertEmoji('☹️')">☹️</span>
                    <span class="emoji-item" onclick="insertEmoji('😮')">😮</span>
                    <span class="emoji-item" onclick="insertEmoji('😯')">😯</span>
                    <span class="emoji-item" onclick="insertEmoji('😲')">😲</span>
                    <span class="emoji-item" onclick="insertEmoji('😳')">😳</span>
                    <span class="emoji-item" onclick="insertEmoji('🥺')">🥺</span>
                    <span class="emoji-item" onclick="insertEmoji('😦')">😦</span>
                    <span class="emoji-item" onclick="insertEmoji('😧')">😧</span>
                    <span class="emoji-item" onclick="insertEmoji('😨')">😨</span>
                    <span class="emoji-item" onclick="insertEmoji('😰')">😰</span>
                    <span class="emoji-item" onclick="insertEmoji('😥')">😥</span>
                    <span class="emoji-item" onclick="insertEmoji('😢')">😢</span>
                    <span class="emoji-item" onclick="insertEmoji('😭')">😭</span>
                    <span class="emoji-item" onclick="insertEmoji('😱')">😱</span>
                    <span class="emoji-item" onclick="insertEmoji('😖')">😖</span>
                    <span class="emoji-item" onclick="insertEmoji('😣')">😣</span>
                    <span class="emoji-item" onclick="insertEmoji('😞')">😞</span>
                    <span class="emoji-item" onclick="insertEmoji('😓')">😓</span>
                    <span class="emoji-item" onclick="insertEmoji('😩')">😩</span>
                    <span class="emoji-item" onclick="insertEmoji('😫')">😫</span>
                    <span class="emoji-item" onclick="insertEmoji('🥱')">🥱</span>
                    <span class="emoji-item" onclick="insertEmoji('😤')">😤</span>
                    <span class="emoji-item" onclick="insertEmoji('😡')">😡</span>
                    <span class="emoji-item" onclick="insertEmoji('😠')">😠</span>
                    <span class="emoji-item" onclick="insertEmoji('🤬')">🤬</span>
                    <span class="emoji-item" onclick="insertEmoji('👍')">👍</span>
                    <span class="emoji-item" onclick="insertEmoji('👎')">👎</span>
                    <span class="emoji-item" onclick="insertEmoji('👌')">👌</span>
                    <span class="emoji-item" onclick="insertEmoji('✌️')">✌️</span>
                    <span class="emoji-item" onclick="insertEmoji('🤞')">🤞</span>
                    <span class="emoji-item" onclick="insertEmoji('🤟')">🤟</span>
                    <span class="emoji-item" onclick="insertEmoji('❤️')">❤️</span>
                    <span class="emoji-item" onclick="insertEmoji('🧡')">🧡</span>
                    <span class="emoji-item" onclick="insertEmoji('💛')">💛</span>
                    <span class="emoji-item" onclick="insertEmoji('💚')">💚</span>
                    <span class="emoji-item" onclick="insertEmoji('💙')">💙</span>
                    <span class="emoji-item" onclick="insertEmoji('💜')">💜</span>
                    <span class="emoji-item" onclick="insertEmoji('🖤')">🖤</span>
                    <span class="emoji-item" onclick="insertEmoji('💔')">💔</span>
                    <span class="emoji-item" onclick="insertEmoji('❣️')">❣️</span>
                    <span class="emoji-item" onclick="insertEmoji('💕')">💕</span>
                    <span class="emoji-item" onclick="insertEmoji('💞')">💞</span>
                    <span class="emoji-item" onclick="insertEmoji('💓')">💓</span>
                    <span class="emoji-item" onclick="insertEmoji('💗')">💗</span>
                    <span class="emoji-item" onclick="insertEmoji('💖')">💖</span>
                    <span class="emoji-item" onclick="insertEmoji('💘')">💘</span>
                    <span class="emoji-item" onclick="insertEmoji('💝')">💝</span>
                    <span class="emoji-item" onclick="insertEmoji('⭐')">⭐</span>
                    <span class="emoji-item" onclick="insertEmoji('🌟')">🌟</span>
                    <span class="emoji-item" onclick="insertEmoji('✨')">✨</span>
                    <span class="emoji-item" onclick="insertEmoji('💫')">💫</span>
                    <span class="emoji-item" onclick="insertEmoji('🔥')">🔥</span>
                    <span class="emoji-item" onclick="insertEmoji('💯')">💯</span>
                    <span class="emoji-item" onclick="insertEmoji('🎉')">🎉</span>
                    <span class="emoji-item" onclick="insertEmoji('🎊')">🎊</span>
                    <span class="emoji-item" onclick="insertEmoji('😎')">😎</span>
                    <span class="emoji-item" onclick="insertEmoji('🙏')">🙏</span>
                    <span class="emoji-item" onclick="insertEmoji('💪')">💪</span>
                    <span class="emoji-item" onclick="insertEmoji('🤝')">🤝</span>
                    <span class="emoji-item" onclick="insertEmoji('🙌')">🙌</span>
                    <span class="emoji-item" onclick="insertEmoji('👏')">👏</span>
                    <span class="emoji-item" onclick="insertEmoji('👋')">👋</span>
                    <span class="emoji-item" onclick="insertEmoji('🤙')">🤙</span>
                    <span class="emoji-item" onclick="insertEmoji('💼')">💼</span>
                    <span class="emoji-item" onclick="insertEmoji('🎯')">🎯</span>
                    <span class="emoji-item" onclick="insertEmoji('💡')">💡</span>
                    <span class="emoji-item" onclick="insertEmoji('❤️‍🔥')">❤️‍🔥</span>
                    <span class="emoji-item" onclick="insertEmoji('👀')">👀</span>
                    <span class="emoji-item" onclick="insertEmoji('👄')">👄</span>
                    <span class="emoji-item" onclick="insertEmoji('👅')">👅</span>
                    <span class="emoji-item" onclick="insertEmoji('💋')">💋</span>
                </div>
            </div>
            
            <div id="imagePreviewContainer" class="mb-2 p-2 border rounded-4 bg-light d-none" style="position:relative; width:fit-content;">
                <img id="imagePreview" src="" alt="preview" style="max-height:100px; border-radius:12px;">
                <button type="button" class="btn-close btn-sm position-absolute top-0 start-100 translate-middle bg-white border rounded-circle" onclick="clearImageSelection()"></button>
            </div>

<?php
$dmTxt = ($dmLang === 'en') ? [
    'placeholderDefault' => 'Type a message...',
    'placeholderImage' => 'Image selected! Add a caption (optional)...',
    'placeholderSticker' => 'Sticker selected!',
    'sendingLock' => 'Sending',
    'cooldownLock' => 'Wait 1s...',
    'waitCountdown' => 'Please wait 4 seconds before sending again.',
    'maxOneImg' => 'You can only send 1 image per message.',
    'badFormat' => 'Image must be JPG, PNG, GIF, or WebP.',
    'maxSize' => 'Maximum image size is 1 MB.',
    'emptyMsg' => 'Write a message or choose 1 image first.',
    'waitingBubble' => 'Waiting to send...',
    'sendFailed' => 'Failed to send message.',
    'connErr' => 'Connection issue while sending message.'
] : [
    'placeholderDefault' => 'Ketik pesan...',
    'placeholderImage' => 'Gambar dipilih! Tambah caption (opsional)...',
    'placeholderSticker' => 'Stiker dipilih!',
    'sendingLock' => 'Mengirim',
    'cooldownLock' => 'Jeda 1 dtk...',
    'waitCountdown' => 'Tunggu jeda 4 detik sebelum mengirim lagi.',
    'maxOneImg' => 'Hanya boleh mengirim 1 gambar per pesan.',
    'badFormat' => 'Format gambar harus JPG, PNG, GIF, atau WebP.',
    'maxSize' => 'Ukuran gambar maksimal 1 MB.',
    'emptyMsg' => 'Tulis pesan atau pilih 1 gambar terlebih dahulu.',
    'waitingBubble' => 'Menunggu dikirim...',
    'sendFailed' => 'Gagal mengirim pesan.',
    'connErr' => 'Koneksi bermasalah saat mengirim pesan.'
];
?>
            <form method="POST" id="dmSendForm" class="d-flex gap-2 align-items-center" enctype="multipart/form-data" onsubmit="return handleDmSubmit(event)">
                <?= csrfField() ?>
                <input type="hidden" name="receiver_id" value="<?= $with_user['id'] ?>">
                <input type="hidden" name="sticker_path" id="selectedSticker" value="">
                
                <input type="file" name="dm_image" id="dmImageInput" class="d-none" accept="<?= $dmAllowGif ? 'image/jpeg,image/png,image/gif,image/webp' : 'image/jpeg,image/png,image/webp' ?>" onchange="previewImage(this)">
                <span class="emoji-picker-toggle" id="dmAttachBtn" onclick="pickDmImage()" title="Kirim 1 gambar (maks 1 MB · <?= (int)$dmPerks['dm_webp_p'] ?>p WebP)"><i class="bi bi-image"></i></span>
                
                <span class="emoji-picker-toggle" id="dmEmojiBtn" onclick="toggleEmojiPanel()" title="Emoji"><i class="bi bi-emoji-smile"></i></span>
                <?php if ($dmAllowSticker): ?>
                <span class="sticker-picker-toggle" id="dmStickerBtn" onclick="pickDmSticker()" title="Stiker GIF (<?= (int)$dmStickerUsed ?>/<?= (int)$dmStickerLimit ?>)"><i class="bi bi-gem"></i></span>
                <?php endif; ?>
                <input type="text" name="content" id="dmContent" class="form-control rounded-pill border bg-light px-4" placeholder="<?= htmlspecialchars($dmTxt['placeholderDefault']) ?>" autocomplete="off" aria-label="Message">
                <button type="submit" name="send_dm" id="dmSendBtn" class="btn btn-primary rounded-pill px-4 send-btn d-inline-flex align-items-center justify-content-center" title="Send"><i class="bi bi-send-fill"></i></button>
            </form>
        </div>
    </div>
    <?php else: ?>
    <div class="flex-grow-1 d-flex align-items-center justify-content-center text-muted">
        <div class="text-center">
            <i class="bi bi-chat-dots display-3 mb-3 d-block opacity-25"></i>
            <p>Choose a conversation or start a new one.</p>
        </div>
    </div>
    <?php endif; ?>
</div>

<script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">
const DM_TXT = <?= json_encode($dmTxt) ?>;
const DM_MAX_IMAGE_BYTES = 1024 * 1024;
const DM_WEBP_P = <?= (int)$dmPerks['dm_webp_p'] ?>;
const DM_POST_COOLDOWN_MS = <?= (int)$dmPerks['post_cooldown_ms'] ?>;
const DM_ALLOW_GIF = <?= $dmAllowGif ? 'true' : 'false' ?>;
const DM_ALLOWED_TYPES = DM_ALLOW_GIF
    ? ['image/jpeg', 'image/png', 'image/gif', 'image/webp']
    : ['image/jpeg', 'image/png', 'image/webp'];
const DM_WITH_USER = <?= json_encode($with_user['username'] ?? '') ?>;
const DM_ROOT_PATH = <?= json_encode($root_path ?? '../') ?>;
let dmSelectedFile = null;
let dmSelectedPreviewUrl = '';
let dmIsSending = false;
let dmLastId = <?= (int)($lastDmId ?? 0) ?>;
const dmKnownIds = new Set(Array.from(document.querySelectorAll('#chatWindow [data-dm-id]')).map(el => Number(el.getAttribute('data-dm-id'))));

const cw = document.getElementById('chatWindow');
if (cw) cw.scrollTop = cw.scrollHeight;

function notifyDmError(msg) {
    if (typeof triggerNotif === 'function') {
        triggerNotif(msg, 'error');
    } else {
        alert(msg);
    }
}

function escapeDmHtml(str) {
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
}

function pickDmImage() {
    if (dmIsSending) return;
    const inp = document.getElementById('dmImageInput');
    if (inp) inp.click();
}

function setDmImageFiles(files) {
    if (!files || files.length === 0) return;
    if (files.length > 1) {
        notifyDmError(DM_TXT.maxOneImg);
        return;
    }
    const file = files[0];
    if (file.size > DM_MAX_IMAGE_BYTES) {
        notifyDmError(DM_TXT.maxSize);
        return;
    }
    const applyFile = () => {
        if (!DM_ALLOWED_TYPES.includes(file.type)) {
            notifyDmError(DM_TXT.badFormat);
            return;
        }
        if (dmSelectedPreviewUrl) URL.revokeObjectURL(dmSelectedPreviewUrl);
        dmSelectedFile = file;
        dmSelectedPreviewUrl = URL.createObjectURL(file);
        document.getElementById('imagePreview').src = dmSelectedPreviewUrl;
        document.getElementById('imagePreviewContainer').classList.remove('d-none');
        document.getElementById('dmContent').placeholder = DM_TXT.placeholderImage;
    };
    if (typeof window.pqValidateImageFile === 'function') {
        window.pqValidateImageFile(file, DM_ALLOWED_TYPES).then(res => {
            if (!res || !res.valid) {
                notifyDmError((res && res.error) ? res.error : DM_TXT.badFormat);
                const inp = document.getElementById('dmImageInput');
                if (inp) inp.value = '';
                return;
            }
            applyFile();
        });
    } else {
        applyFile();
    }
}

function previewImage(input) {
    if (input.files && input.files.length > 0) {
        setDmImageFiles(input.files);
        if (!dmSelectedFile) input.value = '';
    }
}

function clearImageSelection(keepUrl) {
    dmSelectedFile = null;
    if (!keepUrl && dmSelectedPreviewUrl) URL.revokeObjectURL(dmSelectedPreviewUrl);
    if (!keepUrl) dmSelectedPreviewUrl = '';
    const inp = document.getElementById('dmImageInput');
    if (inp) inp.value = '';
    if (!keepUrl) {
        const stInp = document.getElementById('selectedSticker');
        if (stInp) stInp.value = '';
    }
    document.getElementById('imagePreview').src = '';
    document.getElementById('imagePreviewContainer').classList.add('d-none');
    document.getElementById('dmContent').placeholder = DM_TXT.placeholderDefault;
}

function pickDmSticker() {
    if (dmIsSending) return;
    if (typeof window.openPqStickerPicker !== 'function') {
        notifyDmError('Picker stiker belum siap, muat ulang halaman.');
        return;
    }
    window.openPqStickerPicker(function(stickerPath) {
        clearImageSelection();
        const stInp = document.getElementById('selectedSticker');
        if (stInp) stInp.value = stickerPath;
        const cleanSrc = DM_ROOT_PATH + String(stickerPath || '').replace(/^\/+/, '');
        document.getElementById('imagePreview').src = cleanSrc;
        document.getElementById('imagePreviewContainer').classList.remove('d-none');
        document.getElementById('dmContent').placeholder = DM_TXT.placeholderSticker;
    });
}

function closeDmEmojiPanel() {
    const panel = document.getElementById('emojiPanel');
    if (panel) panel.classList.remove('is-open');
}

function toggleEmojiPanel() {
    if (dmIsSending) return;
    const panel = document.getElementById('emojiPanel');
    if (panel) {
        panel.classList.toggle('is-open');
    }
}

function insertEmoji(emoji) {
    if (dmIsSending) return;
    const input = document.getElementById('dmContent');
    if (input) {
        input.value += emoji;
        input.focus();
        closeDmEmojiPanel();
    }
}

document.addEventListener('click', function(e) {
    const emojiPanel = document.getElementById('emojiPanel');
    const emojiToggle = document.getElementById('dmEmojiBtn');
    if (emojiPanel && emojiToggle && !emojiPanel.contains(e.target) && !emojiToggle.contains(e.target)) {
        closeDmEmojiPanel();
    }
});

const dmContentEl = document.getElementById('dmContent');
if (dmContentEl) {
    dmContentEl.addEventListener('input', function() {
        document.getElementById('selectedSticker').value = '';
        this.placeholder = DM_TXT.placeholderDefault;
    });
    dmContentEl.addEventListener('paste', function(e) {
        if (dmIsSending) { e.preventDefault(); return; }
        const items = e.clipboardData && e.clipboardData.items ? Array.from(e.clipboardData.items) : [];
        const imgItems = items.filter(it => it.type && it.type.startsWith('image/'));
        if (imgItems.length > 1) {
            e.preventDefault();
            notifyDmError(DM_TXT.maxOneImg);
            return;
        }
        if (imgItems.length === 1) {
            const f = imgItems[0].getAsFile();
            if (f) {
                e.preventDefault();
                setDmImageFiles([f]);
            }
        }
    });
}

function buildDmPendingRow(text, previewUrl, stickerSrc) {
    const row = document.createElement('div');
    row.className = 'chat-pending-row';

    const timerPill = document.createElement('div');
    timerPill.className = 'chat-pending-timer-pill';
    timerPill.innerHTML = `
        <span class="pq-black-clock" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none">
                <circle cx="12" cy="12" r="9.5" stroke="#ffffff" stroke-opacity="0.28" stroke-width="1.6" stroke-dasharray="2.5 2.5" class="pq-clock-sweep"/>
                <circle cx="12" cy="12" r="1.4" fill="#ffffff"/>
                <line x1="12" y1="12" x2="12" y2="6.2" stroke="#ffffff" stroke-width="2" stroke-linecap="round" class="pq-clock-hand"/>
                <line x1="12" y1="12" x2="15.5" y2="12" stroke="#94a3b8" stroke-width="1.6" stroke-linecap="round"/>
            </svg>
        </span>
        <span class="pq-count-wrap"><span class="pq-count-digit">3</span></span>
        <span class="pq-timer-progress"></span>
    `;

    const isStickerOrImg = Boolean(stickerSrc || previewUrl);
    const bubble = document.createElement('div');
    bubble.className = 'chat-bubble chat-me chat-bubble-pending' + (isStickerOrImg ? ' sticker-bubble' : '');

    let inner = '';
    if (stickerSrc) {
        inner += '<img src="' + escapeDmHtml(stickerSrc) + '" alt="sticker">';
    } else if (previewUrl) {
        inner += '<img src="' + escapeDmHtml(previewUrl) + '" alt="image" style="max-width:200px;max-height:200px;border-radius:8px;display:block;margin-bottom:' + (text ? '8px' : '0') + ';">';
    }
    const cleanText = (stickerSrc && text === '[Sticker]') ? '' : text;
    if (cleanText) {
        if (cleanText.trim().toLowerCase() === '!ping') {
            inner += '<div style="font-size:.9rem;"><span class="badge bg-warning text-dark me-1"><i class="bi bi-telephone-fill"></i> Ping</span> <strong>!ping</strong> <span style="font-size:.78rem;opacity:.8;">(Memanggil...)</span></div>';
        } else {
            inner += '<div style="font-size:.9rem;">' + escapeDmHtml(cleanText) + '</div>';
        }
    }
    inner += '<div class="pq-pending-time" style="font-size:.65rem;opacity:.6;text-align:right;margin-top:4px;">' + escapeDmHtml(DM_TXT.waitingBubble) + '</div>';
    bubble.innerHTML = inner;

    row.appendChild(timerPill);
    row.appendChild(bubble);
    return { row, timerPill, bubble };
}

function updateDmCountDigit(timerPill, val) {
    const wrap = timerPill.querySelector('.pq-count-wrap');
    if (wrap) wrap.innerHTML = '<span class="pq-count-digit">' + val + '</span>';
}

function appendDmServerMessage(item) {
    if (!cw || !item || dmKnownIds.has(Number(item.id))) return;
    dmKnownIds.add(Number(item.id));
    dmLastId = Math.max(dmLastId, Number(item.id));

    if (item.is_ping && !item.is_mine && typeof showIncomingPingCall === 'function') {
        showIncomingPingCall({
            id: item.id,
            sender_username: item.sender_name,
            sender_avatar: item.sender_avatar || '',
            link: '../dm/?with=' + encodeURIComponent(item.sender_name)
        });
    }

    const row = document.createElement('div');
    row.className = 'd-flex ' + (item.is_mine ? 'justify-content-end' : 'justify-content-start') + ' mb-1';
    row.setAttribute('data-dm-id', String(item.id));

    const isStickerOrImg = Boolean(item.sticker_url || item.image_url);
    let html = '<div class="chat-bubble ' + (item.is_mine ? 'chat-me' : 'chat-other') + (isStickerOrImg ? ' sticker-bubble' : '') + '">';
    if (!item.is_mine && item.sender_name) {
        html += '<div style="font-size:.68rem;font-weight:700;opacity:.7;">@' + escapeDmHtml(item.sender_name) + '</div>';
    }
    if (item.sticker_url) {
        html += '<img src="' + escapeDmHtml(item.sticker_url) + '" alt="sticker">';
    }
    if (item.image_url) {
        html += '<a href="' + escapeDmHtml(item.image_url) + '" target="_blank"><img src="' + escapeDmHtml(item.image_url) + '" alt="image" class="dm-img-thumb" style="max-width:200px;max-height:200px;border-radius:8px;display:block;margin-bottom:' + (item.caption ? '8px' : '0') + ';"></a>';
    }
    if (item.is_ping) {
        html += '<div style="font-size:.9rem;"><span class="badge bg-warning text-dark me-1"><i class="bi bi-telephone-fill"></i> Ping</span> <strong>!ping</strong></div>';
    } else if (item.caption) {
        html += '<div style="font-size:.9rem;">' + escapeDmHtml(item.caption) + '</div>';
    }
    const seenTick = item.is_mine ? (item.sender_seen ? ' <span title="Dibaca" style="color:#60a5fa;font-weight:700;">✓✓</span>' : ' <span title="Terkirim">✓</span>') : '';
    html += '<div style="font-size:.65rem;opacity:.6;text-align:right;margin-top:4px;">' + escapeDmHtml(item.time_str || '') + seenTick + '</div>';
    html += '</div>';

    row.innerHTML = html;
    cw.appendChild(row);
    cw.scrollTop = cw.scrollHeight;
}

function handleDmSubmit(e) {
    e.preventDefault();
    if (!cw) return false;
    if (dmIsSending) {
        notifyDmError(DM_TXT.waitCountdown);
        return false;
    }

    const msgInput = document.getElementById('dmContent');
    const sendBtn = document.getElementById('dmSendBtn');
    const attachBtn = document.getElementById('dmAttachBtn');
    const emojiBtn = document.getElementById('dmEmojiBtn');
    const stickerBtn = document.getElementById('dmStickerBtn');
    const stickerHidden = document.getElementById('selectedSticker');
    const receiverEl = document.querySelector('#dmSendForm input[name="receiver_id"]');
    const csrfEl = document.querySelector('#dmSendForm input[name="csrf_token"]');

    const msgText = (msgInput.value || '').trim();
    const stickerPath = (stickerHidden ? stickerHidden.value : '').trim();
    const fileToSend = dmSelectedFile;
    const previewUrlToKeep = dmSelectedPreviewUrl;

    if (!msgText && !stickerPath && !fileToSend) {
        notifyDmError(DM_TXT.emptyMsg);
        return false;
    }
    if (fileToSend && fileToSend.size > DM_MAX_IMAGE_BYTES) {
        notifyDmError(DM_TXT.maxSize);
        return false;
    }

    const resolveAsset = (p) => {
        if (!p) return '';
        if (/^(https?:)?\/\//i.test(p) || p.startsWith('/')) return p;
        return DM_ROOT_PATH + p.replace(/^\/+/, '');
    };

    dmIsSending = true;
    msgInput.value = '';
    if (stickerHidden) stickerHidden.value = '';
    clearImageSelection(true);

    msgInput.disabled = true;
    sendBtn.disabled = true;
    if (attachBtn) attachBtn.style.pointerEvents = 'none';
    if (emojiBtn) emojiBtn.style.pointerEvents = 'none';
    if (stickerBtn) stickerBtn.style.pointerEvents = 'none';
    closeDmEmojiPanel();

    const { row, timerPill, bubble } = buildDmPendingRow(msgText, previewUrlToKeep, resolveAsset(stickerPath));
    cw.appendChild(row);
    cw.scrollTop = cw.scrollHeight;

    const setBtnCountdown = (sec) => {
        sendBtn.innerHTML = '<span style="font-size:.78rem;font-weight:800;">' + sec + 's</span>';
        msgInput.placeholder = DM_TXT.sendingLock + ' (' + sec + 's)...';
    };
    const unlockDmComposer = () => {
        dmIsSending = false;
        msgInput.disabled = false;
        sendBtn.disabled = false;
        if (attachBtn) attachBtn.style.pointerEvents = '';
        if (emojiBtn) emojiBtn.style.pointerEvents = '';
        if (stickerBtn) stickerBtn.style.pointerEvents = '';
        msgInput.placeholder = DM_TXT.placeholderDefault;
        sendBtn.innerHTML = '<i class="bi bi-send-fill"></i>';
    };

    const webpPromise = (fileToSend && window.pqPrepareWebpFile)
        ? window.pqPrepareWebpFile(fileToSend, DM_WEBP_P)
        : Promise.resolve(fileToSend);

    setBtnCountdown(3);
    setTimeout(() => {
        updateDmCountDigit(timerPill, 2);
        setBtnCountdown(2);
    }, 1000);
    setTimeout(() => {
        updateDmCountDigit(timerPill, 1);
        setBtnCountdown(1);
    }, 2000);

    setTimeout(() => {
        timerPill.classList.add('is-fading-out');
        sendBtn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

        webpPromise.then(finalFile => {
            const fd = new FormData();
            fd.append('ajax_dm', '1');
            fd.append('csrf_token', csrfEl ? csrfEl.value : '');
            fd.append('receiver_id', receiverEl ? receiverEl.value : '0');
            fd.append('content', msgText);
            fd.append('sticker_path', stickerPath);
            if (finalFile) fd.append('dm_image', finalFile, finalFile.name || 'image.webp');

            return fetch('index.php?with=' + encodeURIComponent(DM_WITH_USER), { method: 'POST', body: fd });
        })
            .then(r => r.json())
            .then(res => {
                setTimeout(() => { if (timerPill.parentNode) timerPill.remove(); }, 340);
                if (!res || !res.success || !res.item) {
                    row.remove();
                    if (previewUrlToKeep) URL.revokeObjectURL(previewUrlToKeep);
                    msgInput.value = msgText;
                    if (stickerHidden) stickerHidden.value = stickerPath;
                    notifyDmError((res && res.error) ? res.error : DM_TXT.sendFailed);
                    unlockDmComposer();
                    return;
                }

                const item = res.item;
                dmKnownIds.add(Number(item.id));
                dmLastId = Math.max(dmLastId, Number(item.id));

                row.setAttribute('data-dm-id', String(item.id));
                bubble.classList.remove('chat-bubble-pending');
                bubble.classList.add('chat-bubble-settled');

                const timeEl = bubble.querySelector('.pq-pending-time');
                if (timeEl) {
                    timeEl.textContent = item.time_str || '';
                    timeEl.style.opacity = '.6';
                }
                if (item.image_url) {
                    const imgEl = bubble.querySelector('img');
                    if (imgEl) imgEl.src = item.image_url;
                }
                if (previewUrlToKeep) setTimeout(() => URL.revokeObjectURL(previewUrlToKeep), 500);

                if (DM_POST_COOLDOWN_MS > 0) {
                    // +1s cooldown after send (3s send + 1s cooldown = 4s anti-spam)
                    msgInput.placeholder = DM_TXT.cooldownLock;
                    sendBtn.innerHTML = '<span style="font-size:.78rem;font-weight:800;">1s</span>';
                    setTimeout(() => {
                        unlockDmComposer();
                        msgInput.focus();
                    }, DM_POST_COOLDOWN_MS);
                } else {
                    // Super / Moderator / Admin skip extra 1s cooldown after send
                    unlockDmComposer();
                    msgInput.focus();
                }
            })
            .catch(() => {
                timerPill.remove();
                row.remove();
                if (previewUrlToKeep) URL.revokeObjectURL(previewUrlToKeep);
                msgInput.value = msgText;
                if (stickerHidden) stickerHidden.value = stickerPath;
                notifyDmError(DM_TXT.connErr);
                unlockDmComposer();
            });
    }, 3000);

    return false;
}

if (DM_WITH_USER) {
    setInterval(() => {
        if (document.hidden) return;
        fetch('index.php?with=' + encodeURIComponent(DM_WITH_USER) + '&fetch_since=' + encodeURIComponent(dmLastId))
            .then(r => r.json())
            .then(res => {
                if (res && res.success && Array.isArray(res.items)) {
                    res.items.forEach(appendDmServerMessage);
                }
            })
            .catch(() => {});
    }, 4000);
}
</script>

<?php require '../includes/footer.php'; ?>
