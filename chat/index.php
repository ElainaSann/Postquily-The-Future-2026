<?php
$root_path = '../'; $api_path = '../api/'; $home_url = '../index.php';
$current_page = 'chat'; $page_title = 'Public Chat';
require '../includes/config.php';
require '../includes/functions.php';
require '../includes/stiker_config.php';
require '../includes/auth_handler.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['fetch_since'])) {
    header('Content-Type: application/json; charset=utf-8');
    $sinceId = max(0, (int)$_GET['fetch_since']);
    $stmt = $db->prepare('SELECT public_chat.*, users.username, users.avatar_url, users.role, COALESCE(users.ql_level, 1) as ql_level FROM public_chat JOIN users ON public_chat.user_id=users.id WHERE public_chat.id > :since ORDER BY public_chat.id ASC LIMIT 100');
    $stmt->bindValue(':since', $sinceId, SQLITE3_INTEGER);
    $res = $stmt->execute();
    $items = [];
    $myId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
    while ($ch = $res->fetchArray(SQLITE3_ASSOC)) {
        $items[] = [
            'id' => (int)$ch['id'],
            'user_id' => (int)$ch['user_id'],
            'username' => $ch['username'],
            'role' => $ch['role'] ?? 'user',
            'ql_level' => (int)($ch['ql_level'] ?? 1),
            'is_mine' => ($myId > 0 && $myId === (int)$ch['user_id']),
            'avatar_html' => getAvatarHtml($ch['username'], $ch['avatar_url'] ?? '', 28),
            'badge_html' => getAdminCheckmarkHtml($ch['role'] ?? 'user', 13, (int)($ch['ql_level'] ?? 1)),
            'message' => (string)($ch['message'] ?? ''),
            'image_url' => (string)($ch['image_url'] ?? ''),
            'sticker_url' => (string)($ch['sticker_path'] ?? ''),
            'time_str' => formatLocalTime($ch['created_at'], 'H:i'),
        ];
    }
    echo json_encode(['success' => true, 'items' => $items]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['send_chat']) || isset($_POST['ajax_chat']))) {
    $isAjax = isset($_POST['ajax_chat']) && $_POST['ajax_chat'] === '1';
    $sendJsonError = function (string $msg, int $statusCode = 400) use ($isAjax) {
        if ($isAjax) {
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => $msg]);
            exit;
        }
        header('Location: index.php?chat_err=' . urlencode($msg));
        exit;
    };

    if (!isset($_SESSION['user_id'])) {
        $sendJsonError('Silakan login terlebih dahulu.', 401);
    }
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $sendJsonError('Sesi tidak valid, silakan muat ulang halaman.', 403);
    }

    $uid = (int)$_SESSION['user_id'];
    $actStmt = $db->prepare('SELECT is_active FROM users WHERE id = :id LIMIT 1');
    $actStmt->bindValue(':id', $uid, SQLITE3_INTEGER);
    $actRow = $actStmt->execute()->fetchArray(SQLITE3_NUM);
    $isActive = $actRow ? (int)$actRow[0] : 0;
    if ($isActive !== 1) {
        $sendJsonError('Akun Anda sedang dinonaktifkan.', 403);
    }

    $chatPerks = getUserTierPerks($db, $uid);
    $nowTs = microtime(true);
    if (isset($_SESSION['last_public_chat_ts']) && ($nowTs - (float)$_SESSION['last_public_chat_ts']) < $chatPerks['server_cooldown_sec']) {
        $waitSec = $chatPerks['post_cooldown_ms'] > 0 ? 4 : 3;
        $sendJsonError("Tunggu jeda {$waitSec} detik sebelum mengirim pesan berikutnya.", 429);
    }

    $rawMessage = trim((string)($_POST['chat_message'] ?? ''));
    $imageUrl = '';

    if (isset($_FILES['chat_image'])) {
        if (is_array($_FILES['chat_image']['name'])) {
            $sendJsonError('Hanya boleh mengirim 1 gambar per pesan.');
        }
        $imgErr = $_FILES['chat_image']['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($imgErr !== UPLOAD_ERR_NO_FILE) {
            $maxBytes = 1024 * 1024; // 1 MB max
            if ($imgErr === UPLOAD_ERR_INI_SIZE || $imgErr === UPLOAD_ERR_FORM_SIZE || ((int)($_FILES['chat_image']['size'] ?? 0) > $maxBytes)) {
                $sendJsonError('Ukuran gambar maksimal 1 MB.');
            }
            $allowGif = !empty($chatPerks['allow_gif_public_chat']);
            $upload = handleImageUpload($_FILES['chat_image'], $allowGif, $maxBytes, [
                'sub_dir'        => 'public_chat',
                'date_partition' => true,
                'target_webp_p'  => (int)$chatPerks['public_chat_webp_p'],
            ]);
            if (!$upload['success']) {
                $sendJsonError($upload['error']);
            }
            $imageUrl = $upload['path'];
        }
    }

    $rawSticker = trim((string)($_POST['sticker_path'] ?? ''));
    $stickerPath = '';
    if ($rawSticker !== '') {
        if (empty($chatPerks['allow_sticker_public_chat'])) {
            $sendJsonError('Stiker di Public Chat tersedia mulai paket Medium & Super.', 403);
        }
        if (!userOwnsSticker($stiker_db, $uid, $rawSticker)) {
            $sendJsonError('Stiker tidak valid atau bukan milik akun Anda.');
        }
        $stickerPath = ltrim($rawSticker, '/');
    }

    if ($rawMessage === '' && $imageUrl === '' && $stickerPath === '') {
        $sendJsonError('Tulis pesan atau pilih gambar/stiker untuk dikirim.');
    }

    $censored = $rawMessage !== '' ? censorMessage($rawMessage) : ['text' => '', 'violation' => false];

    $stmt = $db->prepare('INSERT INTO public_chat (user_id, message, image_url, sticker_path) VALUES (:u,:m,:img,:stk)');
    $stmt->bindValue(':u', $uid, SQLITE3_INTEGER);
    $stmt->bindValue(':m', $censored['text'], SQLITE3_TEXT);
    $stmt->bindValue(':img', $imageUrl, SQLITE3_TEXT);
    $stmt->bindValue(':stk', $stickerPath, SQLITE3_TEXT);
    $stmt->execute();
    $newId = (int)$db->lastInsertRowID();
    $_SESSION['last_public_chat_ts'] = $nowTs;
    if (function_exists('recordUserQlAction')) {
        recordUserQlAction($db, $uid, 'chat');
    }

    if ($isAjax) {
        $rowStmt = $db->prepare('SELECT public_chat.*, users.username, users.avatar_url, users.role, COALESCE(users.ql_level, 1) as ql_level FROM public_chat JOIN users ON public_chat.user_id=users.id WHERE public_chat.id = :id');
        $rowStmt->bindValue(':id', $newId, SQLITE3_INTEGER);
        $ch = $rowStmt->execute()->fetchArray(SQLITE3_ASSOC);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => true,
            'warned' => !empty($censored['violation']),
            'item' => [
                'id' => (int)$ch['id'],
                'user_id' => (int)$ch['user_id'],
                'username' => $ch['username'],
                'role' => $ch['role'] ?? 'user',
                'ql_level' => (int)($ch['ql_level'] ?? 1),
                'is_mine' => true,
                'avatar_html' => getAvatarHtml($ch['username'], $ch['avatar_url'] ?? '', 28),
                'badge_html' => getAdminCheckmarkHtml($ch['role'] ?? 'user', 13, (int)($ch['ql_level'] ?? 1)),
                'message' => (string)($ch['message'] ?? ''),
                'image_url' => (string)($ch['image_url'] ?? ''),
                'sticker_url' => (string)($ch['sticker_path'] ?? ''),
                'time_str' => formatLocalTime($ch['created_at'], 'H:i'),
            ]
        ]);
        exit;
    }

    header('Location: index.php' . ($censored['violation'] ? '?warned=1' : ''));
    exit;
}

require '../includes/header.php';
$chatErrBanner = trim((string)($_GET['chat_err'] ?? ''));
?>

<style>
.chat-page-shell {
    display: flex;
    flex-direction: column;
    height: calc(100vh - 64px);
    height: calc(100dvh - 64px);
    min-height: 320px;
    max-width: 600px;
    margin: 0 auto;
    background: #fafafa;
}
.chat-page-shell .chat-container {
    flex: 1 1 auto;
    min-height: 0;
    height: auto !important;
    width: 100%;
    overscroll-behavior: contain;
    -webkit-overflow-scrolling: touch;
}
#chatComposerWrap {
    flex-shrink: 0;
}
@media (max-width: 576px) {
    .chat-page-shell {
        height: calc(100vh - 162px);
        height: calc(100dvh - 162px);
    }
}
.chat-bubble {
    contain: layout style;
}
.chat-img-thumb {
    pointer-events: auto !important;
    cursor: zoom-in;
    display: block;
    width: 100%;
    max-width: 260px;
    max-height: 240px;
    object-fit: cover;
    border-radius: 14px;
    border: 1px solid rgba(0, 0, 0, .08);
    background: #f1f5f9;
}
.chat-me .chat-img-thumb {
    border-color: rgba(255, 255, 255, .18);
}
#chatImagePreviewBar {
    display: none;
    align-items: center;
    gap: 10px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 8px 10px;
    margin-bottom: 10px;
    animation: pqPreviewSlideIn .2s cubic-bezier(.22, 1, .36, 1);
    will-change: transform, opacity;
}
#chatImagePreviewBar.is-visible {
    display: flex;
}
#chatImagePreviewThumb {
    pointer-events: auto !important;
    width: 52px;
    height: 52px;
    object-fit: cover;
    border-radius: 12px;
    border: 1px solid #cbd5e1;
    flex-shrink: 0;
}
@keyframes pqPreviewSlideIn {
    from { opacity: 0; transform: translate3d(0, 6px, 0); }
    to { opacity: 1; transform: translate3d(0, 0, 0); }
}

.chat-pending-row {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    margin-bottom: 0.5rem;
}
.chat-pending-timer-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: rgba(255, 255, 255, .96);
    border: 1px solid rgba(15, 23, 42, .12);
    border-radius: 999px;
    padding: 4px 6px;
    margin-bottom: 6px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, .06);
    position: relative;
    overflow: hidden;
    animation: pqTimerFadeIn .28s cubic-bezier(.22, 1, .36, 1) forwards;
}
.chat-pending-timer-pill.is-fading-out {
    animation: pqTimerFadeOut .32s cubic-bezier(.4, 0, 1, 1) forwards;
}
.pq-black-clock {
    width: 22px;
    height: 22px;
    border-radius: 50%;
    background: #111111;
    color: #fff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.pq-black-clock svg {
    width: 15px;
    height: 15px;
    display: block;
}
.pq-black-clock .pq-clock-hand {
    transform-origin: 12px 12px;
    animation: pqClockSpin 1s linear infinite;
}
.pq-black-clock .pq-clock-sweep {
    transform-origin: 12px 12px;
    animation: pqClockSpin 3s linear infinite reverse;
}
.pq-count-wrap {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 18px;
    height: 20px;
    border-radius: 999px;
    background: #111;
    color: #fff;
    font-size: .75rem;
    font-weight: 800;
    padding: 0 6px;
    overflow: hidden;
}
.pq-count-digit {
    display: inline-block;
    animation: pqDigitFadeCycle .96s cubic-bezier(.22, 1, .36, 1) forwards;
}
.pq-timer-progress {
    position: absolute;
    left: 0;
    bottom: 0;
    height: 2px;
    width: 100%;
    background: #111;
    transform-origin: left center;
    animation: pqTimerBarShrink 3s linear forwards;
}

.chat-bubble.chat-bubble-pending {
    opacity: .45;
    transform: translate3d(0, 0, 0) scale(.985);
    border: 1.5px dashed rgba(255, 255, 255, .45);
    transition: opacity .35s cubic-bezier(.22, 1, .36, 1), transform .35s cubic-bezier(.22, 1, .36, 1);
}
.chat-bubble.chat-bubble-settled {
    opacity: 1;
    transform: translate3d(0, 0, 0) scale(1);
    transition: opacity .35s cubic-bezier(.22, 1, .36, 1), transform .35s cubic-bezier(.22, 1, .36, 1);
    animation: pqBubbleSettle .32s cubic-bezier(.22, 1, .36, 1);
}

@keyframes pqTimerFadeIn {
    from { opacity: 0; transform: translate3d(0, 6px, 0) scale(.92); }
    to { opacity: 1; transform: translate3d(0, 0, 0) scale(1); }
}
@keyframes pqTimerFadeOut {
    from { opacity: 1; transform: translate3d(0, 0, 0) scale(1); }
    to { opacity: 0; transform: translate3d(0, -6px, 0) scale(.9); }
}
@keyframes pqClockSpin {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}
@keyframes pqDigitFadeCycle {
    0% { opacity: 0; transform: translate3d(0, -7px, 0) scale(1.25); }
    20% { opacity: 1; transform: translate3d(0, 0, 0) scale(1); }
    78% { opacity: 1; transform: translate3d(0, 0, 0) scale(1); }
    100% { opacity: 0; transform: translate3d(0, 7px, 0) scale(.8); }
}
@keyframes pqTimerBarShrink {
    from { transform: scaleX(1); }
    to { transform: scaleX(0); }
}
@keyframes pqBubbleSettle {
    0% { transform: scale(.985); }
    55% { transform: scale(1.015); }
    100% { transform: scale(1); }
}
.chat-attach-btn {
    width: 42px;
    height: 42px;
    border-radius: 50%;
    border: 1px solid #e2e8f0;
    background: #f8fafc;
    color: #0f172a;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    transition: background .18s ease, transform .18s ease;
}
.chat-attach-btn:hover {
    background: #e2e8f0;
}
.chat-attach-btn.has-file {
    background: #0f172a;
    color: #fff;
    border-color: #0f172a;
}
</style>

<div class="chat-page-shell">
<?php if ($chatErrBanner !== ''): ?>
<div class="alert alert-warning rounded-4 mx-3 mt-2 mb-0 py-2 px-3 small" role="alert">
    <?= htmlspecialchars($chatErrBanner) ?>
</div>
<?php endif; ?>

<div class="chat-container" id="chatWindow">
<?php
$chats = $db->query('SELECT public_chat.*, users.username, users.avatar_url, users.role, COALESCE(users.ql_level, 1) as ql_level FROM public_chat JOIN users ON public_chat.user_id=users.id ORDER BY public_chat.id ASC LIMIT 100');
$lastChatId = 0;
while ($ch = $chats->fetchArray(SQLITE3_ASSOC)):
    $lastChatId = max($lastChatId, (int)$ch['id']);
    $is_mine = (isset($_SESSION['user_id']) && (int)$_SESSION['user_id'] === (int)$ch['user_id']);
    $imgPath = trim((string)($ch['image_url'] ?? ''));
    $stkPath = trim((string)($ch['sticker_path'] ?? ''));
    $msgText = trim((string)($ch['message'] ?? ''));
?>
<div class="d-flex <?= $is_mine ? 'justify-content-end' : 'justify-content-start' ?> mb-2 align-items-end gap-2" data-chat-id="<?= (int)$ch['id'] ?>">
    <?php if (!$is_mine): ?><?= getAvatarHtml($ch['username'], $ch['avatar_url'] ?? '', 28) ?><?php endif; ?>
    <div class="chat-bubble <?= $is_mine ? 'chat-me' : 'chat-other' ?>">
        <div class="mb-1" style="font-size:.68rem;font-weight:800;opacity:.92;">
            <a href="../profile/<?= urlencode($ch['username']) ?>" class="d-inline-flex align-items-center gap-1 flex-wrap" style="color:<?= $is_mine ? '#ffffff' : 'inherit' ?>;text-decoration:none;"><span>@<?= htmlspecialchars($ch['username']) ?></span><?= getAdminCheckmarkHtml($ch['role'] ?? 'user', 13, max(1, (int)($ch['ql_level'] ?? 1))) ?></a>
        </div>
        <?php if ($stkPath !== ''): ?>
        <div class="<?= ($msgText !== '' || $imgPath !== '') ? 'mb-2' : 'mb-1' ?><?= !$is_mine ? ' mt-1' : '' ?>">
            <img src="../<?= htmlspecialchars(ltrim($stkPath, '/')) ?>" alt="Sticker" style="max-width:140px;max-height:140px;object-fit:contain;border-radius:12px;">
        </div>
        <?php endif; ?>
        <?php if ($imgPath !== ''): ?>
        <div class="<?= $msgText !== '' ? 'mb-2' : 'mb-1' ?><?= (!$is_mine && $stkPath === '') ? ' mt-1' : '' ?>">
            <img src="../<?= htmlspecialchars(ltrim($imgPath, '/')) ?>" class="chat-img-thumb" alt="Chat image" onclick="openChatImageModal(this.src)">
        </div>
        <?php endif; ?>
        <?php if ($msgText !== ''): ?>
        <div style="font-size:.9rem;"><?= nl2br(htmlspecialchars($msgText)) ?></div>
        <?php endif; ?>
        <div style="font-size:.65rem;opacity:.5;text-align:right;"><?= formatLocalTime($ch['created_at'], 'H:i') ?></div>
    </div>
</div>
<?php endwhile; ?>
</div>

<?php
$viewerChatPerks = !empty($_SESSION['user_id'])
    ? getUserTierPerks($db, (int)$_SESSION['user_id'])
    : ['tier' => 'free', 'public_chat_webp_p' => 360, 'post_cooldown_ms' => 1000, 'allow_gif_public_chat' => false, 'allow_sticker_public_chat' => false];
$chatWebpP = (int)$viewerChatPerks['public_chat_webp_p'];
$chatCooldownMs = (int)$viewerChatPerks['post_cooldown_ms'];
$chatAllowGif = !empty($viewerChatPerks['allow_gif_public_chat']);
$chatAllowSticker = !empty($viewerChatPerks['allow_sticker_public_chat']);
$chatLang = getEffectiveLanguage($db);
$chatTxt = ($chatLang === 'en') ? [
    'attachTitle' => "Send 1 image (max 1 MB · {$chatWebpP}p WebP)",
    'placeholderDefault' => 'Type a public message...',
    'placeholderCaption' => 'Add image caption (optional)...',
    'maxOneImg' => 'You can only send 1 image per message.',
    'badFormat' => 'Image must be JPG, PNG, GIF, or WebP.',
    'maxSize' => 'Image size exceeds 1 MB limit',
    'imgMeta' => "Max 1 MB · {$chatWebpP}p WebP",
    'waitCountdown' => 'Please wait before sending again.',
    'sendingLock' => 'Sending',
    'cooldownLock' => 'Wait 1s...',
    'emptyMsg' => 'Write a message or choose 1 image first.',
    'waitingBubble' => 'Waiting to send...',
    'sendFailed' => 'Failed to send message.',
    'warnCensor' => 'Message contains censored words.',
    'connErr' => 'Connection issue while sending message.',
    'uploadingAlt' => 'Uploading image',
    'removeImg' => 'Remove image',
    'close' => 'Close'
] : [
    'attachTitle' => "Kirim 1 gambar (maks 1 MB · {$chatWebpP}p WebP)",
    'placeholderDefault' => 'Ketik pesan publik...',
    'placeholderCaption' => 'Tambah caption gambar (opsional)...',
    'maxOneImg' => 'Hanya boleh mengirim 1 gambar per pesan.',
    'badFormat' => 'Format gambar harus JPG, PNG, GIF, atau WebP.',
    'maxSize' => 'Ukuran gambar melebihi batas maksimal 1 MB',
    'imgMeta' => "Maks 1 MB · {$chatWebpP}p WebP",
    'waitCountdown' => 'Tunggu jeda selesai sebelum mengirim lagi.',
    'sendingLock' => 'Mengirim',
    'cooldownLock' => 'Jeda 1 dtk...',
    'emptyMsg' => 'Tulis pesan atau pilih 1 gambar terlebih dahulu.',
    'waitingBubble' => 'Menunggu dikirim...',
    'sendFailed' => 'Gagal mengirim pesan.',
    'warnCensor' => 'Pesan mengandung kata yang disensor.',
    'connErr' => 'Koneksi bermasalah saat mengirim pesan.',
    'uploadingAlt' => 'Mengunggah gambar',
    'removeImg' => 'Hapus gambar',
    'close' => 'Tutup'
];
?>
<div class="p-3 border-top bg-white" id="chatComposerWrap">
    <div id="chatImagePreviewBar">
        <img id="chatImagePreviewThumb" src="" alt="Preview" onclick="openChatImageModal(this.src)">
        <div class="flex-grow-1 min-w-0">
            <div class="fw-bold small text-truncate" id="chatImagePreviewName"></div>
            <div class="text-muted" style="font-size:.72rem;" id="chatImagePreviewMeta"></div>
        </div>
        <button type="button" class="btn btn-sm btn-outline-secondary rounded-circle d-inline-flex align-items-center justify-content-center" style="width:28px;height:28px;padding:0;" onclick="clearChatImage()" aria-label="<?= htmlspecialchars($chatTxt['removeImg']) ?>">
            <i class="bi bi-x-lg" style="font-size:.75rem;"></i>
        </button>
    </div>
    <form method="POST" enctype="multipart/form-data" id="publicChatForm" onsubmit="return handlePublicChatSubmit(event)">
        <?= csrfField() ?>
        <input type="file" name="chat_image" id="chatImageInput" accept="<?= $chatAllowGif ? 'image/jpeg,image/png,image/gif,image/webp' : 'image/jpeg,image/png,image/webp' ?>" class="d-none">
        <input type="hidden" name="sticker_path" id="chatStickerPath" value="">
        <div class="d-flex align-items-center gap-2">
            <button type="button" class="chat-attach-btn" id="chatAttachBtn" title="<?= htmlspecialchars($chatTxt['attachTitle']) ?>" onclick="pickChatImage()">
                <i class="bi bi-image"></i>
            </button>
            <?php if ($chatAllowSticker): ?>
            <button type="button" class="chat-attach-btn" id="chatStickerBtn" title="Kirim Stiker" onclick="pickChatSticker()">
                <i class="bi bi-gem"></i>
            </button>
            <?php endif; ?>
            <div class="input-group flex-grow-1">
                <input type="text" name="chat_message" id="chatMessageInput" class="form-control border-0 bg-light px-4 rounded-start-pill" placeholder="<?= htmlspecialchars($chatTxt['placeholderDefault']) ?>" autocomplete="off">
                <button type="submit" name="send_chat" id="chatSendBtn" class="btn btn-dark px-4 rounded-end-pill d-inline-flex align-items-center gap-2">
                    <i class="bi bi-send-fill"></i>
                </button>
            </div>
        </div>
    </form>
</div>
</div>

<div class="modal fade" id="chatImageModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content bg-transparent border-0 shadow-none">
            <div class="modal-body p-0 text-center position-relative">
                <button type="button" class="btn-close btn-close-white position-absolute top-0 end-0 m-3 bg-dark rounded-circle p-2" data-bs-dismiss="modal" aria-label="<?= htmlspecialchars($chatTxt['close']) ?>"></button>
                <img id="chatLightboxImg" src="" alt="Preview" style="max-width:100%;max-height:82vh;border-radius:18px;box-shadow:0 20px 50px rgba(0,0,0,.45);pointer-events:auto;">
            </div>
        </div>
    </div>
</div>

<script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">
const CHAT_TXT = <?= json_encode($chatTxt) ?>;
const CHAT_MAX_IMAGE_BYTES = 1024 * 1024;
const CHAT_WEBP_P = <?= (int)$chatWebpP ?>;
const CHAT_POST_COOLDOWN_MS = <?= (int)$chatCooldownMs ?>;
const CHAT_ALLOW_GIF = <?= $chatAllowGif ? 'true' : 'false' ?>;
const CHAT_ALLOWED_TYPES = CHAT_ALLOW_GIF
    ? ['image/jpeg', 'image/png', 'image/gif', 'image/webp']
    : ['image/jpeg', 'image/png', 'image/webp'];
let chatSelectedFile = null;
let chatSelectedPreviewUrl = '';
let chatSelectedSticker = '';
let chatIsSending = false;
let chatLastId = <?= (int)$lastChatId ?>;
const chatKnownIds = new Set(Array.from(document.querySelectorAll('#chatWindow [data-chat-id]')).map(el => Number(el.getAttribute('data-chat-id'))));

const cw = document.getElementById('chatWindow');
if (cw) cw.scrollTop = cw.scrollHeight;

function notifyChatError(msg) {
    if (typeof triggerNotif === 'function') {
        triggerNotif(msg, 'error');
    } else {
        alert(msg);
    }
}

function openChatImageModal(src) {
    if (!src) return;
    const img = document.getElementById('chatLightboxImg');
    if (img) img.src = src;
    if (window.bootstrap && bootstrap.Modal) {
        new bootstrap.Modal(document.getElementById('chatImageModal')).show();
    }
}

function pickChatImage() {
    if (!checkAuth()) return;
    if (chatIsSending) return;
    const input = document.getElementById('chatImageInput');
    if (input) input.click();
}

function pickChatSticker() {
    if (!checkAuth()) return;
    if (chatIsSending || typeof window.openPqStickerPicker !== 'function') return;
    window.openPqStickerPicker(function(stickerPath) {
        clearChatImage();
        chatSelectedSticker = stickerPath;
        const hidden = document.getElementById('chatStickerPath');
        if (hidden) hidden.value = stickerPath;
        document.getElementById('chatImagePreviewThumb').src = '../' + stickerPath.replace(/^\/+/, '');
        document.getElementById('chatImagePreviewName').textContent = 'Sticker';
        document.getElementById('chatImagePreviewMeta').textContent = 'Stiker terpilih · siap dikirim';
        document.getElementById('chatImagePreviewBar').classList.add('is-visible');
        const stBtn = document.getElementById('chatStickerBtn');
        if (stBtn) stBtn.classList.add('has-file');
    });
}

function formatBytesKB(bytes) {
    if (bytes < 1024) return bytes + ' B';
    return Math.round(bytes / 1024) + ' KB';
}

function setChatImageFile(files) {
    if (!files || files.length === 0) return;
    if (files.length > 1) {
        notifyChatError(CHAT_TXT.maxOneImg);
        return;
    }
    const file = files[0];
    if (file.size > CHAT_MAX_IMAGE_BYTES) {
        notifyChatError(CHAT_TXT.maxSize + ' (' + (file.size / (1024 * 1024)).toFixed(2) + ' MB).');
        return;
    }
    const applyFile = () => {
        if (!CHAT_ALLOWED_TYPES.includes(file.type)) {
            notifyChatError(CHAT_TXT.badFormat);
            return;
        }
        if (chatSelectedPreviewUrl) URL.revokeObjectURL(chatSelectedPreviewUrl);
        chatSelectedFile = file;
        chatSelectedPreviewUrl = URL.createObjectURL(file);

        document.getElementById('chatImagePreviewThumb').src = chatSelectedPreviewUrl;
        document.getElementById('chatImagePreviewName').textContent = file.name;
        document.getElementById('chatImagePreviewMeta').textContent = formatBytesKB(file.size) + ' / ' + CHAT_TXT.imgMeta;
        document.getElementById('chatImagePreviewBar').classList.add('is-visible');
        document.getElementById('chatAttachBtn').classList.add('has-file');
        document.getElementById('chatMessageInput').placeholder = CHAT_TXT.placeholderCaption;
    };
    if (typeof window.pqValidateImageFile === 'function') {
        window.pqValidateImageFile(file, CHAT_ALLOWED_TYPES).then(res => {
            if (!res || !res.valid) {
                notifyChatError((res && res.error) ? res.error : CHAT_TXT.badFormat);
                const input = document.getElementById('chatImageInput');
                if (input) input.value = '';
                return;
            }
            applyFile();
        });
    } else {
        applyFile();
    }
}

function clearChatImage(keepUrl) {
    chatSelectedFile = null;
    chatSelectedSticker = '';
    if (!keepUrl && chatSelectedPreviewUrl) {
        URL.revokeObjectURL(chatSelectedPreviewUrl);
    }
    if (!keepUrl) chatSelectedPreviewUrl = '';
    const input = document.getElementById('chatImageInput');
    if (input) input.value = '';
    const stInput = document.getElementById('chatStickerPath');
    if (stInput) stInput.value = '';
    document.getElementById('chatImagePreviewBar').classList.remove('is-visible');
    document.getElementById('chatAttachBtn').classList.remove('has-file');
    const stBtn = document.getElementById('chatStickerBtn');
    if (stBtn) stBtn.classList.remove('has-file');
    document.getElementById('chatMessageInput').placeholder = CHAT_TXT.placeholderDefault;
}

document.getElementById('chatImageInput').addEventListener('change', function () {
    if (this.files && this.files.length > 0) {
        setChatImageFile(this.files);
        if (!chatSelectedFile) this.value = '';
    }
});

document.getElementById('chatMessageInput').addEventListener('paste', function (e) {
    const items = e.clipboardData && e.clipboardData.items ? Array.from(e.clipboardData.items) : [];
    const imgItems = items.filter(it => it.type && it.type.startsWith('image/'));
    if (imgItems.length > 1) {
        e.preventDefault();
        notifyChatError(CHAT_TXT.maxOneImg);
        return;
    }
    if (imgItems.length === 1) {
        const f = imgItems[0].getAsFile();
        if (f) {
            e.preventDefault();
            setChatImageFile([f]);
        }
    }
});

function escapeChatHtml(str) {
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
}

function buildPendingRow(text, previewUrl, stickerPath) {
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

    const bubble = document.createElement('div');
    bubble.className = 'chat-bubble chat-me chat-bubble-pending';

    let inner = '';
    if (stickerPath) {
        inner += '<div class="' + ((text || previewUrl) ? 'mb-2' : 'mb-1') + '"><img src="../' + escapeChatHtml(stickerPath.replace(/^\/+/, '')) + '" alt="Sticker" style="max-width:140px;max-height:140px;object-fit:contain;border-radius:12px;"></div>';
    }
    if (previewUrl) {
        inner += '<div class="' + (text ? 'mb-2' : 'mb-1') + '"><img src="' + escapeChatHtml(previewUrl) + '" class="chat-img-thumb" alt="' + escapeChatHtml(CHAT_TXT.uploadingAlt) + '" onclick="openChatImageModal(this.src)"></div>';
    }
    if (text) {
        inner += '<div style="font-size:.9rem;">' + escapeChatHtml(text).replace(/\n/g, '<br>') + '</div>';
    }
    inner += '<div class="pq-pending-time" style="font-size:.65rem;opacity:.55;text-align:right;">' + escapeChatHtml(CHAT_TXT.waitingBubble) + '</div>';
    bubble.innerHTML = inner;

    row.appendChild(timerPill);
    row.appendChild(bubble);
    return { row, timerPill, bubble };
}

function updatePendingCountDigit(timerPill, val) {
    const wrap = timerPill.querySelector('.pq-count-wrap');
    if (wrap) {
        wrap.innerHTML = '<span class="pq-count-digit">' + val + '</span>';
    }
}

function appendServerMessage(item) {
    if (!item || chatKnownIds.has(Number(item.id))) return;
    chatKnownIds.add(Number(item.id));
    chatLastId = Math.max(chatLastId, Number(item.id));

    const row = document.createElement('div');
    row.className = 'd-flex ' + (item.is_mine ? 'justify-content-end' : 'justify-content-start') + ' mb-2 align-items-end gap-2';
    row.setAttribute('data-chat-id', String(item.id));

    let html = '';
    if (!item.is_mine) {
        html += item.avatar_html || '';
    }
    html += '<div class="chat-bubble ' + (item.is_mine ? 'chat-me' : 'chat-other') + '">';
    html += '<div class="mb-1" style="font-size:.68rem;font-weight:800;opacity:.92;"><a href="../profile/' + encodeURIComponent(item.username) + '" class="d-inline-flex align-items-center gap-1 flex-wrap" style="color:' + (item.is_mine ? '#ffffff' : 'inherit') + ';text-decoration:none;"><span>@' + escapeChatHtml(item.username) + '</span>' + (item.badge_html || '') + '</a></div>';
    if (item.sticker_url) {
        html += '<div class="' + ((item.message || item.image_url) ? 'mb-2' : 'mb-1') + (!item.is_mine ? ' mt-1' : '') + '"><img src="../' + escapeChatHtml(item.sticker_url.replace(/^\/+/, '')) + '" alt="Sticker" style="max-width:140px;max-height:140px;object-fit:contain;border-radius:12px;"></div>';
    }
    if (item.image_url) {
        html += '<div class="' + (item.message ? 'mb-2' : 'mb-1') + ((!item.is_mine && !item.sticker_url) ? ' mt-1' : '') + '"><img src="../' + escapeChatHtml(item.image_url.replace(/^\/+/, '')) + '" class="chat-img-thumb" alt="Chat image" onclick="openChatImageModal(this.src)"></div>';
    }
    if (item.message) {
        html += '<div style="font-size:.9rem;">' + escapeChatHtml(item.message).replace(/\n/g, '<br>') + '</div>';
    }
    html += '<div style="font-size:.65rem;opacity:.5;text-align:right;">' + escapeChatHtml(item.time_str || '') + '</div>';
    html += '</div>';

    row.innerHTML = html;
    cw.appendChild(row);
    cw.scrollTop = cw.scrollHeight;
}

function handlePublicChatSubmit(e) {
    if (!checkAuth(e)) return false;
    e.preventDefault();
    if (chatIsSending) {
        notifyChatError(CHAT_TXT.waitCountdown);
        return false;
    }

    const msgInput = document.getElementById('chatMessageInput');
    const sendBtn = document.getElementById('chatSendBtn');
    const attachBtn = document.getElementById('chatAttachBtn');
    const stickerBtn = document.getElementById('chatStickerBtn');
    const csrfEl = document.querySelector('#publicChatForm input[name="csrf_token"]');
    const msgText = (msgInput.value || '').trim();
    const fileToSend = chatSelectedFile;
    const stickerToSend = chatSelectedSticker;
    const previewUrlToKeep = chatSelectedPreviewUrl;

    if (!msgText && !fileToSend && !stickerToSend) {
        notifyChatError(CHAT_TXT.emptyMsg);
        return false;
    }
    if (fileToSend && fileToSend.size > CHAT_MAX_IMAGE_BYTES) {
        notifyChatError(CHAT_TXT.maxSize + '.');
        return false;
    }

    chatIsSending = true;
    msgInput.value = '';
    clearChatImage(true);
    msgInput.disabled = true;
    sendBtn.disabled = true;
    attachBtn.disabled = true;
    if (stickerBtn) stickerBtn.disabled = true;

    const { row, timerPill, bubble } = buildPendingRow(msgText, previewUrlToKeep, stickerToSend);
    cw.appendChild(row);
    cw.scrollTop = cw.scrollHeight;

    const setBtnCountdown = (sec) => {
        sendBtn.innerHTML = '<span style="font-size:.78rem;font-weight:800;">' + sec + 's</span>';
        msgInput.placeholder = CHAT_TXT.sendingLock + ' (' + sec + 's)...';
    };
    const unlockComposer = () => {
        chatIsSending = false;
        msgInput.disabled = false;
        sendBtn.disabled = false;
        attachBtn.disabled = false;
        if (stickerBtn) stickerBtn.disabled = false;
        msgInput.placeholder = CHAT_TXT.placeholderDefault;
        sendBtn.innerHTML = '<i class="bi bi-send-fill"></i>';
    };
    const webpPromise = (fileToSend && window.pqPrepareWebpFile)
        ? window.pqPrepareWebpFile(fileToSend, CHAT_WEBP_P)
        : Promise.resolve(fileToSend);

    setBtnCountdown(3);

    setTimeout(() => {
        updatePendingCountDigit(timerPill, 2);
        setBtnCountdown(2);
    }, 1000);

    setTimeout(() => {
        updatePendingCountDigit(timerPill, 1);
        setBtnCountdown(1);
    }, 2000);

    setTimeout(() => {
        timerPill.classList.add('is-fading-out');
        sendBtn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

        webpPromise.then(finalFile => {
            const fd = new FormData();
            fd.append('ajax_chat', '1');
            fd.append('csrf_token', csrfEl ? csrfEl.value : '');
            fd.append('chat_message', msgText);
            if (stickerToSend) {
                fd.append('sticker_path', stickerToSend);
            }
            if (finalFile) {
                fd.append('chat_image', finalFile, finalFile.name || 'image.webp');
            }

            return fetch('index.php', { method: 'POST', body: fd });
        })
            .then(r => r.json())
            .then(res => {
                setTimeout(() => { if (timerPill.parentNode) timerPill.remove(); }, 340);
                if (!res || !res.success || !res.item) {
                    row.remove();
                    if (previewUrlToKeep) URL.revokeObjectURL(previewUrlToKeep);
                    msgInput.value = msgText;
                    notifyChatError((res && res.error) ? res.error : CHAT_TXT.sendFailed);
                    unlockComposer();
                    return;
                }

                const item = res.item;
                chatKnownIds.add(Number(item.id));
                chatLastId = Math.max(chatLastId, Number(item.id));

                row.setAttribute('data-chat-id', String(item.id));
                bubble.classList.remove('chat-bubble-pending');
                bubble.classList.add('chat-bubble-settled');
                if (!bubble.querySelector('.chat-settled-author')) {
                    const hdr = document.createElement('div');
                    hdr.className = 'mb-1 chat-settled-author';
                    hdr.style.cssText = 'font-size:.68rem;font-weight:800;opacity:.92;';
                    hdr.innerHTML = '<a href="../profile/' + encodeURIComponent(item.username) + '" class="d-inline-flex align-items-center gap-1 flex-wrap" style="color:#ffffff;text-decoration:none;"><span>@' + escapeChatHtml(item.username) + '</span>' + (item.badge_html || '') + '</a>';
                    bubble.insertBefore(hdr, bubble.firstChild);
                }

                const timeEl = bubble.querySelector('.pq-pending-time');
                if (timeEl) {
                    timeEl.textContent = item.time_str || '';
                    timeEl.style.opacity = '.5';
                }

                const thumbImg = bubble.querySelector('.chat-img-thumb');
                if (thumbImg && item.image_url) {
                    thumbImg.src = '../' + item.image_url.replace(/^\/+/, '');
                }
                if (previewUrlToKeep) {
                    setTimeout(() => URL.revokeObjectURL(previewUrlToKeep), 500);
                }

                if (res.warned && typeof triggerNotif === 'function') {
                    triggerNotif(CHAT_TXT.warnCensor, 'warning');
                }

                if (CHAT_POST_COOLDOWN_MS > 0) {
                    // Hold composer locked for 1 more second after send (3s send + 1s cooldown = 4s anti-spam)
                    msgInput.placeholder = CHAT_TXT.cooldownLock;
                    sendBtn.innerHTML = '<span style="font-size:.78rem;font-weight:800;">1s</span>';
                    setTimeout(() => {
                        unlockComposer();
                        msgInput.focus();
                    }, CHAT_POST_COOLDOWN_MS);
                } else {
                    // Super / Moderator / Admin skip extra 1s cooldown after send
                    unlockComposer();
                    msgInput.focus();
                }
            })
            .catch(() => {
                timerPill.remove();
                row.remove();
                if (previewUrlToKeep) URL.revokeObjectURL(previewUrlToKeep);
                msgInput.value = msgText;
                notifyChatError(CHAT_TXT.connErr);
                unlockComposer();
            });
    }, 3000);

    return false;
}

setInterval(() => {
    if (document.hidden) return;
    fetch('index.php?fetch_since=' + encodeURIComponent(chatLastId))
        .then(r => r.json())
        .then(res => {
            if (res && res.success && Array.isArray(res.items)) {
                res.items.forEach(appendServerMessage);
            }
        })
        .catch(() => {});
}, 4000);
</script>

<?php require '../includes/footer.php'; ?>
