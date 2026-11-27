<?php

declare(strict_types=1);

$root_path = '../';
$api_path = '../api/';
$home_url = '../index.php';
$current_page = 'factions';
$wide_layout = true;
$hide_right_sidebar = true;

require '../includes/config.php';
require '../includes/functions.php';
require '../includes/stiker_config.php';
require '../includes/auth_handler.php';

ensureFactionSchema($db);

$slug = trim((string)($_GET['slug'] ?? ''));
$faction = $slug !== '' ? getFactionBySlug($db, $slug) : null;
if (!$faction) {
    http_response_code(404);
    $page_title = 'Faksi Tidak Ditemukan';
    require '../includes/header.php';
    echo '<div class="p-5 text-center"><h6 class="fw-bold">Faksi tidak ditemukan</h6><a href="index.php" class="btn btn-outline-dark btn-sm rounded-3 mt-2">Kembali ke Factions</a></div>';
    require '../includes/footer.php';
    exit;
}

$factionId = (int)$faction['id'];
$accentColor = sanitizeSolidHexColor((string)$faction['accent_color'], '#2563eb');
$page_title = $faction['name'] . ' [' . $faction['short_code'] . ']';

$uid = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
$membership = $uid > 0 ? getUserFactionMembership($db, $factionId, $uid) : null;
$isSiteAdmin = $uid > 0 && isSiteAdminUser($db, $uid);
$isMemberOrAdmin = ($membership !== null) || $isSiteAdmin;

$canPostAnnouncement = $uid > 0 && factionUserHasPermission($db, $factionId, $uid, 'post_announcement');
$canPin = $uid > 0 && factionUserHasPermission($db, $factionId, $uid, 'pin_message');
$canDeleteMsg = $uid > 0 && factionUserHasPermission($db, $factionId, $uid, 'delete_message');
$canMute = $uid > 0 && factionUserHasPermission($db, $factionId, $uid, 'mute_member');
$canKick = $uid > 0 && factionUserHasPermission($db, $factionId, $uid, 'kick_member');
$canManageRoles = $uid > 0 && factionUserHasPermission($db, $factionId, $uid, 'manage_roles');
$canManageTopics = $uid > 0 && factionUserHasPermission($db, $factionId, $uid, 'manage_topics');
$canManageQuests = $uid > 0 && factionUserHasPermission($db, $factionId, $uid, 'manage_quests');
$canShoutout = $uid > 0 && factionUserHasPermission($db, $factionId, $uid, 'shoutout_feed');
$canEditBranding = $uid > 0 && factionUserHasPermission($db, $factionId, $uid, 'edit_branding');
$showSettingsTab = $canManageRoles || $canManageTopics || $canManageQuests || $canEditBranding;

$topics = getFactionTopics($db, $factionId);
$activeTopicId = (int)($_GET['topic'] ?? ($topics[0]['id'] ?? 0));
$activeTopic = null;
foreach ($topics as $tp) {
    if ((int)$tp['id'] === $activeTopicId) {
        $activeTopic = $tp;
        break;
    }
}
if (!$activeTopic && !empty($topics)) {
    $activeTopic = $topics[0];
    $activeTopicId = (int)$activeTopic['id'];
}

$activeTab = trim((string)($_GET['tab'] ?? ($isMemberOrAdmin ? 'chat' : 'members')));
if (!in_array($activeTab, ['chat', 'feed', 'quests', 'settings', 'members'], true)) {
    $activeTab = $isMemberOrAdmin ? 'chat' : 'members';
}
if (!$isMemberOrAdmin) {
    $activeTab = 'members';
}

$periodKey = getFactionPeriodKey();
$roles = getFactionRoles($db, $factionId);
$permCatalog = getFactionPermissionCatalog();
$emblemCatalog = getFactionEmblemCatalog();
$userPerks = $uid > 0 ? getUserTierPerks($db, $uid) : getUserTierPerks($db, 0);
$dailyFcp = $uid > 0 ? getUserDailyFcpProgress($db, $uid) : null;

$statStmt = $db->prepare('SELECT total_fcp, active_members, weighted_score FROM faction_period_stats WHERE period_key = :pk AND faction_id = :fid LIMIT 1');
$statStmt->bindValue(':pk', $periodKey, SQLITE3_TEXT);
$statStmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
$statRow = $statStmt->execute()->fetchArray(SQLITE3_ASSOC) ?: ['total_fcp' => 0, 'active_members' => 0, 'weighted_score' => 0];

$initialMessages = [];
$initialPollState = ['max_id' => 0, 'sig' => '0:0:0'];
$pinnedMessage = null;
$userStickers = [];
$quests = [];
$trophies = [];
$analyticsDays = max(3, (int)($userPerks['faction_analytics_days'] ?? 3));
$dailyBars = [];
$shoutoutIds = [];
$feedPosts = [];

if ($isMemberOrAdmin) {
    $initialMessages = ($activeTab === 'chat' && $activeTopicId > 0) ? fetchFactionMessages($db, $factionId, $activeTopicId, 0, 60, $uid) : [];
    if ($activeTab === 'chat' && $activeTopicId > 0) {
        $initialPollState = getFactionTopicPollState($db, $factionId, $activeTopicId);
        $pinnedStmt = $db->prepare('SELECT fm.id, fm.message, u.username FROM faction_messages fm JOIN users u ON fm.user_id = u.id WHERE fm.faction_id = :fid AND fm.topic_id = :tid AND fm.is_pinned = 1 AND fm.is_deleted = 0 ORDER BY fm.id DESC LIMIT 1');
        $pinnedStmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
        $pinnedStmt->bindValue(':tid', $activeTopicId, SQLITE3_INTEGER);
        $pinnedMessage = $pinnedStmt->execute()->fetchArray(SQLITE3_ASSOC) ?: null;
    }

    $userStickers = ($uid > 0 && isset($stiker_db) && $stiker_db instanceof SQLite3 && function_exists('getUserStickers'))
        ? getUserStickers($stiker_db, $uid, false)
        : [];

    if ($activeTab === 'quests') {
        $quests = getFactionQuestsWithProgress($db, $factionId, $uid, $periodKey);
        $trophies = getFactionTrophies($db, $factionId, 12);
        $aStmt = $db->prepare('SELECT date_key, COALESCE(SUM(delta_fcp), 0) AS fcp FROM faction_point_logs WHERE faction_id = :fid AND is_void = 0 GROUP BY date_key ORDER BY date_key DESC LIMIT :lim');
        $aStmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
        $aStmt->bindValue(':lim', $analyticsDays, SQLITE3_INTEGER);
        $aRes = $aStmt->execute();
        while ($aRes && ($ar = $aRes->fetchArray(SQLITE3_ASSOC))) {
            $dailyBars[] = $ar;
        }
        $dailyBars = array_reverse($dailyBars);
    }

    if ($activeTab === 'feed') {
        $soStmt = $db->prepare('SELECT post_id FROM faction_feed_shoutouts WHERE faction_id = :fid ORDER BY id DESC LIMIT 10');
        $soStmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
        $soRes = $soStmt->execute();
        while ($soRes && ($sr = $soRes->fetchArray(SQLITE3_NUM))) {
            $shoutoutIds[] = (int)$sr[0];
        }

        $fpStmt = $db->prepare('
            SELECT p.*, u.username, u.role, u.avatar_url, u.is_premium, COALESCE(u.ql_level, 1) AS ql_level, COALESCE(u.mood_text, "") AS mood_text
            FROM posts p
            JOIN users u ON p.user_id = u.id
            JOIN faction_members fm ON fm.user_id = p.user_id AND fm.faction_id = :fid
            WHERE COALESCE(p.status, "published") = "published" AND p.thread_parent_id IS NULL
            ORDER BY p.created_at DESC
            LIMIT 20
        ');
        $fpStmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
        $fpRes = $fpStmt->execute();
        while ($fpRes && ($pr = $fpRes->fetchArray(SQLITE3_ASSOC))) {
            $feedPosts[] = $pr;
        }
    }
}

$siteUrl = function_exists('getSiteUrl') ? getSiteUrl() : 'https://postquily.com';
$page_title = htmlspecialchars((string)$faction['name']) . ' (' . htmlspecialchars((string)$faction['short_code']) . ')';
$meta_description = !empty($faction['description']) ? trim((string)$faction['description']) : ('Komunitas faksi ' . (string)$faction['name'] . ' di Postquily.');
$canonical_url = $siteUrl . '/factions/' . rawurlencode((string)$faction['slug']);
$og_image = !empty($faction['banner_url']) ? $faction['banner_url'] : '';

require '../includes/header.php';
?>
<style>
.pq-fv{background:#ffffff;color:#09090b;min-height:calc(100vh - 64px);}
.pq-fv-head{padding:16px;border-bottom:1px solid #e4e4e7;}
.pq-fv-back{display:inline-flex;align-items:center;gap:5px;font-size:.78rem;color:#71717a;text-decoration:none;margin-bottom:8px;}
.pq-fv-back:hover{color:#09090b;}
.pq-fv-id{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;flex-wrap:wrap;}
.pq-fv-emblem{width:42px;height:42px;border-radius:10px;border:1px solid #e4e4e7;background:#ffffff;display:flex;align-items:center;justify-content:center;flex-shrink:0;}
.pq-fv-title{font-size:1.12rem;font-weight:800;letter-spacing:-0.02em;margin:0;color:#09090b;}
.pq-fv-code{font-size:.72rem;font-weight:700;letter-spacing:.04em;color:#52525b;text-transform:uppercase;}
.pq-fv-role-chip{display:inline-flex;align-items:center;gap:5px;font-size:.7rem;font-weight:600;color:#3f3f46;border:1px solid #e4e4e7;border-radius:6px;padding:1px 7px;background:#fafafa;}
.pq-fv-role-dot{width:6px;height:6px;border-radius:999px;flex-shrink:0;}
.pq-fv-stats{display:flex;gap:14px;flex-wrap:wrap;font-size:.78rem;color:#71717a;margin-top:6px;font-variant-numeric:tabular-nums;}
.pq-fv-stats strong{color:#09090b;font-weight:600;}
.pq-btn-min{display:inline-flex;align-items:center;justify-content:center;gap:5px;padding:6px 12px;border-radius:8px;font-size:.78rem;font-weight:600;border:1px solid #e4e4e7;background:#ffffff;color:#09090b;text-decoration:none;cursor:pointer;white-space:nowrap;transition:background-color .12s ease;}
.pq-btn-min:hover{background:#f4f4f5;color:#09090b;}
.pq-btn-min.primary{background:<?= htmlspecialchars($accentColor) ?>;border-color:<?= htmlspecialchars($accentColor) ?>;color:#ffffff;}
.pq-btn-min.danger{color:#dc2626;border-color:#fecaca;}
.pq-fv-tabs{display:flex;align-items:center;gap:4px;overflow-x:auto;border-bottom:1px solid #e4e4e7;padding:0 12px;scrollbar-width:none;}
.pq-fv-tabs::-webkit-scrollbar{display:none;}
.pq-fv-tab{display:inline-flex;align-items:center;gap:6px;padding:11px 12px;font-size:.83rem;font-weight:600;color:#71717a;text-decoration:none;white-space:nowrap;border-bottom:2px solid transparent;margin-bottom:-1px;}
.pq-fv-tab:hover{color:#09090b;}
.pq-fv-tab.active{color:#09090b;border-bottom-color:<?= htmlspecialchars($accentColor) ?>;}

/* Chat Layout: responsive Telegram-style sidebar >=860px, clean strip <860px */
.pq-chat-shell{display:grid;grid-template-columns:1fr;min-width:0;}
.pq-topics-nav{display:flex;align-items:center;gap:4px;overflow-x:auto;padding:8px 12px;border-bottom:1px solid #f4f4f5;background:#fafafa;scrollbar-width:none;}
.pq-topics-nav::-webkit-scrollbar{display:none;}
.pq-topic-link{display:flex;align-items:center;gap:6px;padding:6px 10px;border-radius:7px;font-size:.8rem;font-weight:600;color:#52525b;text-decoration:none;white-space:nowrap;border-left:2px solid transparent;}
.pq-topic-link:hover{background:#f4f4f5;color:#09090b;}
.pq-topic-link.active{background:#ffffff;color:#09090b;border:1px solid #e4e4e7;border-left:3px solid <?= htmlspecialchars($accentColor) ?>;}
.pq-chat-main{display:flex;flex-direction:column;min-width:0;}
.pq-topic-bar{padding:10px 16px;border-bottom:1px solid #f4f4f5;display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;}
.pq-pin-strip{padding:8px 16px;background:#fafafa;border-bottom:1px solid #e4e4e7;border-left:3px solid <?= htmlspecialchars($accentColor) ?>;font-size:.78rem;color:#3f3f46;}
.pq-chat-stream{height:clamp(360px,58dvh,600px);overflow-y:auto;padding:10px 16px;display:flex;flex-direction:column;gap:2px;}
.pq-msg-row{padding:8px 10px;border-radius:8px;border-left:2px solid transparent;transition:background-color .1s ease;}
.pq-msg-row:hover{background:#fafafa;}
.pq-msg-row.mine{border-left-color:<?= htmlspecialchars($accentColor) ?>;}
.pq-msg-head{display:flex;align-items:center;justify-content:space-between;gap:8px;}
.pq-msg-author{display:flex;align-items:center;gap:6px;flex-wrap:wrap;min-width:0;}
.pq-msg-time{font-size:.7rem;color:#a1a1aa;font-variant-numeric:tabular-nums;flex-shrink:0;}
.pq-msg-body{font-size:.87rem;line-height:1.45;color:#18181b;white-space:pre-wrap;word-break:break-word;margin-top:3px;padding-left:2px;}
.pq-reply-ref{border-left:2px solid <?= htmlspecialchars($accentColor) ?>;padding:2px 8px;font-size:.75rem;color:#71717a;margin:4px 0;}
.pq-msg-foot{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-top:5px;}
.pq-react-chip{display:inline-flex;align-items:center;gap:3px;padding:1px 7px;border-radius:6px;border:1px solid #e4e4e7;background:#ffffff;font-size:.73rem;cursor:pointer;color:#27272a;}
.pq-react-chip.active{border-color:<?= htmlspecialchars($accentColor) ?>;background:#fafafa;font-weight:700;}
.pq-msg-act{border:none;background:transparent;color:#a1a1aa;font-size:.74rem;padding:2px 5px;border-radius:5px;cursor:pointer;}
.pq-msg-act:hover{background:#f4f4f5;color:#09090b;}
.pq-react-tray{display:none;align-items:center;gap:4px;padding:2px 4px;border:1px solid #e4e4e7;border-radius:7px;background:#ffffff;}
.pq-react-tray.open{display:inline-flex;}
.pq-composer{padding:10px 14px;border-top:1px solid #e4e4e7;background:#ffffff;}
.pq-composer-input{border:1px solid #e4e4e7;border-radius:8px;padding:8px 12px;font-size:.86rem;background:#fafafa;color:#09090b;flex:1;min-width:0;outline:none;}
.pq-composer-input:focus{background:#ffffff;border-color:#09090b;}

/* Flat Sections for Feed, Quests, Members, Settings */
.pq-fv-sec{padding:16px;border-bottom:1px solid #e4e4e7;}
.pq-fv-row{padding:12px 0;border-bottom:1px solid #f4f4f5;}
.pq-fv-row:last-child{border-bottom:none;}
.pq-bar-col{display:flex;flex-direction:column;align-items:center;gap:4px;flex:1;min-width:24px;}
.pq-bar-fill{width:100%;max-width:20px;border-radius:4px 4px 0 0;background:<?= htmlspecialchars($accentColor) ?>;}
@media(min-width:860px){
    .pq-fv-head{padding:20px 24px 16px;}
    .pq-fv-tabs{padding:0 20px;}
    .pq-chat-shell{grid-template-columns:215px minmax(0,1fr);}
    .pq-topics-nav{flex-direction:column;align-items:stretch;overflow-x:visible;padding:12px;border-bottom:none;border-right:1px solid #e4e4e7;background:#fafafa;}
    .pq-chat-stream{padding:14px 20px;}
    .pq-composer{padding:12px 20px;}
    .pq-fv-sec{padding:20px 24px;}
}
@media(max-width:480px){
    .pq-fv-head{padding:14px;}
    .pq-chat-stream{padding:8px 10px;}
    .pq-composer{padding:8px 10px;}
    .pq-fv-sec{padding:14px;}
}
</style>

<div class="pq-fv pq-factions-root">
    <div class="pq-fv-head">
        <a href="index.php" class="pq-fv-back"><i class="bi bi-arrow-left"></i> Semua Faksi</a>
        <div class="pq-fv-id">
            <div class="d-flex align-items-start gap-3" style="min-width:0;flex:1;">
                <div class="pq-fv-emblem"><?= getFactionEmblemSvg((string)$faction['emblem_key'], $accentColor, 22) ?></div>
                <div style="min-width:0;flex:1;">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <h5 class="pq-fv-title"><?= htmlspecialchars((string)$faction['name']) ?></h5>
                        <span class="pq-fv-code"><?= htmlspecialchars((string)$faction['short_code']) ?></span>
                        <?php if ($membership): ?>
                        <span class="pq-fv-role-chip">
                            <span class="pq-fv-role-dot" style="background:<?= htmlspecialchars(sanitizeSolidHexColor((string)$membership['badge_color'])) ?>;"></span>
                            <?= htmlspecialchars((string)$membership['role_name']) ?>
                        </span>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($faction['description'])): ?>
                    <div class="text-muted small mt-1"><?= htmlspecialchars((string)$faction['description']) ?></div>
                    <?php endif; ?>
                    <div class="pq-fv-stats">
                        <span><strong><?= number_format((int)$statRow['weighted_score']) ?></strong> skor</span>
                        <span><strong><?= number_format((int)$statRow['total_fcp']) ?></strong> FCP</span>
                        <span><strong><?= number_format((int)$faction['member_count']) ?></strong>/<?= number_format((int)$faction['max_members']) ?> anggota</span>
                    </div>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <?php if ($uid <= 0): ?>
                    <button type="button" class="pq-btn-min primary" data-bs-toggle="modal" data-bs-target="#authModal">Login untuk Gabung</button>
                <?php elseif (!$membership): ?>
                    <button type="button" id="btnJoinFaction" class="pq-btn-min primary">Gabung Faksi</button>
                <?php else: ?>
                    <?php if ((int)$membership['is_primary'] !== 1): ?>
                    <button type="button" id="btnSetPrimary" class="pq-btn-min">Jadikan Utama</button>
                    <?php else: ?>
                    <span class="pq-fv-role-chip" style="border-color:<?= htmlspecialchars($accentColor) ?>;">
                        <span class="pq-fv-role-dot" style="background:#059669;"></span> Utama · <?= htmlspecialchars($periodKey) ?>
                    </span>
                    <?php endif; ?>
                    <?php if ((int)$faction['owner_id'] !== $uid): ?>
                    <button type="button" id="btnLeaveFaction" class="pq-btn-min danger">Keluar</button>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <nav class="pq-fv-tabs">
        <?php if ($isMemberOrAdmin): ?>
        <a href="?slug=<?= urlencode($slug) ?>&tab=chat&topic=<?= $activeTopicId ?>" class="pq-fv-tab <?= $activeTab === 'chat' ? 'active' : '' ?>">Chat</a>
        <a href="?slug=<?= urlencode($slug) ?>&tab=feed" class="pq-fv-tab <?= $activeTab === 'feed' ? 'active' : '' ?>">Feed</a>
        <a href="?slug=<?= urlencode($slug) ?>&tab=quests" class="pq-fv-tab <?= $activeTab === 'quests' ? 'active' : '' ?>">Misi &amp; FCP</a>
        <a href="?slug=<?= urlencode($slug) ?>&tab=members" class="pq-fv-tab <?= $activeTab === 'members' ? 'active' : '' ?>">Anggota</a>
        <?php if ($showSettingsTab): ?>
        <a href="?slug=<?= urlencode($slug) ?>&tab=settings" class="pq-fv-tab <?= $activeTab === 'settings' ? 'active' : '' ?>">Pengaturan</a>
        <?php endif; ?>
        <?php else: ?>
        <span class="pq-fv-tab active">Anggota</span>
        <?php endif; ?>
    </nav>

    <?php if ($activeTab === 'chat' && $isMemberOrAdmin): ?>
    <div class="pq-chat-shell">
        <aside class="pq-topics-nav">
            <?php foreach ($topics as $tp):
                $isActTp = ((int)$tp['id'] === $activeTopicId);
            ?>
            <a href="?slug=<?= urlencode($slug) ?>&tab=chat&topic=<?= (int)$tp['id'] ?>" class="pq-topic-link <?= $isActTp ? 'active' : '' ?>">
                <i class="bi <?= (int)$tp['is_readonly'] === 1 ? 'bi-megaphone' : 'bi-hash' ?>"></i>
                <span><?= htmlspecialchars((string)$tp['title']) ?></span>
                <?php if ((int)$tp['slow_mode_sec'] > 0): ?><span class="text-muted ms-auto" style="font-size:.7rem;"><?= (int)$tp['slow_mode_sec'] ?>s</span><?php endif; ?>
            </a>
            <?php endforeach; ?>
        </aside>

        <section class="pq-chat-main">
            <?php if ($activeTopic): ?>
            <div class="pq-topic-bar">
                <div class="small">
                    <strong><?= (int)$activeTopic['is_readonly'] === 1 ? 'Pengumuman:' : '#' ?> <?= htmlspecialchars((string)$activeTopic['title']) ?></strong>
                    <?php if (!empty($activeTopic['description'])): ?>
                    <span class="text-muted ms-1">· <?= htmlspecialchars((string)$activeTopic['description']) ?></span>
                    <?php endif; ?>
                </div>
                <?php if ((int)$activeTopic['is_readonly'] === 1): ?>
                <span class="small text-muted">Read-only</span>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if ($pinnedMessage): ?>
            <div class="pq-pin-strip" id="pinnedBanner">
                <i class="bi bi-pin-angle me-1"></i>
                <strong>@<?= htmlspecialchars((string)$pinnedMessage['username']) ?>:</strong>
                <?= htmlspecialchars((string)$pinnedMessage['message']) ?>
            </div>
            <?php endif; ?>

            <div id="factionChatWindow" class="pq-chat-stream">
                <?php if (empty($initialMessages)): ?>
                <div class="text-center text-muted small my-auto py-5">Belum ada pesan di topik ini. Mulai diskusi pertama.</div>
                <?php endif; ?>
            </div>

            <?php if ($uid > 0 && ($membership || $isSiteAdmin)): ?>
                <?php if ($activeTopic && (int)$activeTopic['is_readonly'] === 1 && !$canPostAnnouncement): ?>
                <div class="pq-composer text-center small text-muted">Topik pengumuman hanya dapat diisi oleh Leader, Officer, atau Admin.</div>
                <?php else: ?>
                <form id="factionChatForm" class="pq-composer" enctype="multipart/form-data">
                    <div id="replyPreviewBar" class="pq-reply-ref d-none justify-content-between align-items-center mb-2">
                        <span id="replyPreviewText" class="text-truncate"></span>
                        <button type="button" id="cancelReplyBtn" class="btn-close btn-sm"></button>
                    </div>
                    <input type="hidden" id="replyToIdInput" name="reply_to_id" value="0">
                    <input type="hidden" id="stickerPathInput" name="sticker_path" value="">

                    <?php if (!empty($userStickers)): ?>
                    <div id="factionStickerTray" class="d-none p-2 border rounded-3 bg-light mb-2" style="max-height:110px;overflow-y:auto;">
                        <div class="d-flex gap-2 flex-wrap">
                            <?php foreach ($userStickers as $stk): ?>
                            <button type="button" class="btn btn-sm p-1 border bg-white js-pick-sticker" data-path="<?= htmlspecialchars((string)$stk['file_path']) ?>">
                                <img src="<?= $root_path . htmlspecialchars((string)$stk['file_path']) ?>" alt="stiker" style="width:38px;height:38px;object-fit:contain;">
                            </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="d-flex gap-2 align-items-center">
                        <label class="pq-btn-min px-2" title="Kirim Gambar/GIF" style="cursor:pointer;">
                            <i class="bi bi-image"></i>
                            <input type="file" id="chatImageInput" name="chat_image" accept="image/*" class="d-none">
                        </label>
                        <?php if (!empty($userStickers)): ?>
                        <button type="button" id="toggleStickerTrayBtn" class="pq-btn-min px-2" title="Pilih Stiker"><i class="bi bi-emoji-smile"></i></button>
                        <?php endif; ?>
                        <input type="text" id="chatMessageInput" name="message" class="pq-composer-input" placeholder="Tulis pesan ke #<?= htmlspecialchars((string)($activeTopic['title'] ?? 'chat')) ?>..." maxlength="1200" autocomplete="off">
                        <button type="submit" class="pq-btn-min primary px-3"><i class="bi bi-send"></i></button>
                    </div>
                    <div id="selectedMediaNote" class="small text-muted mt-1 d-none"></div>
                </form>
                <?php endif; ?>
            <?php else: ?>
            <div class="pq-composer text-center small text-muted">Gabung faksi ini terlebih dahulu untuk ikut mengobrol.</div>
            <?php endif; ?>
        </section>
    </div>

    <?php elseif ($activeTab === 'feed'): ?>
    <div class="pq-fv-sec">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h6 class="fw-bold mb-0">Faction Feed &amp; Shoutouts</h6>
            <span class="small text-muted">Kiriman anggota</span>
        </div>
        <?php if (empty($feedPosts)): ?>
        <div class="text-center text-muted small py-5">Belum ada postingan dari anggota faksi ini.</div>
        <?php else: ?>
            <?php foreach ($feedPosts as $post):
                $isShouted = in_array((int)$post['id'], $shoutoutIds, true);
            ?>
            <div class="pq-fv-row">
                <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                    <div class="d-flex align-items-center gap-2 min-width-0">
                        <?= getAvatarHtml((string)$post['username'], (string)($post['avatar_url'] ?? ''), 26) ?>
                        <a href="<?= $root_path ?>profile/<?= urlencode((string)$post['username']) ?>" class="fw-bold text-dark text-decoration-none small">@<?= htmlspecialchars((string)$post['username']) ?></a>
                        <?= getAdminCheckmarkHtml((string)($post['role'] ?? 'user'), 13, (int)($post['ql_level'] ?? 1)) ?>
                        <?php if ($isShouted): ?><span class="pq-fv-role-chip" style="border-color:<?= htmlspecialchars($accentColor) ?>;">Shoutout</span><?php endif; ?>
                    </div>
                    <?php if ($canShoutout): ?>
                    <button type="button" class="pq-btn-min py-1 px-2 js-toggle-shoutout" data-post-id="<?= (int)$post['id'] ?>" style="font-size:.73rem;">
                        <?= $isShouted ? 'Hapus Shoutout' : 'Shoutout' ?>
                    </button>
                    <?php endif; ?>
                </div>
                <div class="small mb-1"><?= nl2br(htmlspecialchars((string)$post['content'])) ?></div>
                <a href="<?= htmlspecialchars(buildPostPath($post, $db, $root_path)) ?>" class="small text-decoration-none text-muted">Lihat detail &rarr;</a>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <?php elseif ($activeTab === 'quests'): ?>
    <?php if ($dailyFcp): ?>
    <div class="pq-fv-sec">
        <div class="d-flex justify-content-between align-items-baseline mb-2 flex-wrap gap-2">
            <h6 class="fw-bold mb-0">FCP Harian Kamu</h6>
            <span class="small fw-bold" style="font-variant-numeric:tabular-nums;"><?= (int)$dailyFcp['total'] ?> / <?= (int)$dailyFcp['total_cap'] ?> FCP</span>
        </div>
        <div class="d-flex gap-4 flex-wrap small text-muted" style="font-variant-numeric:tabular-nums;">
            <span>Check-in: <strong class="text-dark"><?= (int)$dailyFcp['buckets']['checkin']['earned'] ?>/20</strong></span>
            <span>Quest: <strong class="text-dark"><?= (int)$dailyFcp['buckets']['quest']['earned'] ?>/30</strong></span>
            <span>Sosial: <strong class="text-dark"><?= (int)$dailyFcp['buckets']['social']['earned'] ?>/50</strong></span>
        </div>
    </div>
    <?php endif; ?>

    <div class="pq-fv-sec">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h6 class="fw-bold mb-0">Misi Kolektif Faksi</h6>
            <span class="small text-muted"><?= htmlspecialchars($periodKey) ?></span>
        </div>
        <?php foreach ($quests as $q):
            $pct = min(100, (int)round(((int)$q['current_value'] / max(1, (int)$q['target_value'])) * 100));
        ?>
        <div class="pq-fv-row">
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="fw-bold small"><?= htmlspecialchars((string)$q['title']) ?> <?php if ((int)$q['is_custom'] === 1): ?><span class="text-muted fw-normal">· Custom</span><?php endif; ?></div>
                    <div class="text-muted small"><?= htmlspecialchars((string)$q['description']) ?></div>
                </div>
                <span class="small fw-bold text-nowrap">+<?= (int)$q['reward_qle'] ?> QLE</span>
            </div>
            <div class="d-flex justify-content-between small text-muted mt-2 mb-1" style="font-variant-numeric:tabular-nums;">
                <span><?= number_format((int)$q['current_value']) ?> / <?= number_format((int)$q['target_value']) ?> FCP</span>
                <span><?= $pct ?>%</span>
            </div>
            <div style="height:4px;background:#e4e4e7;border-radius:999px;overflow:hidden;">
                <div style="height:100%;width:<?= $pct ?>%;background:<?= htmlspecialchars($accentColor) ?>;"></div>
            </div>
            <div class="mt-2">
                <?php if ($q['is_claimed']): ?>
                    <span class="small text-success fw-semibold">Sudah diklaim</span>
                <?php elseif ($q['is_completed'] && $membership): ?>
                    <button type="button" class="pq-btn-min primary js-claim-fquest" data-quest-key="<?= htmlspecialchars((string)$q['quest_key']) ?>">Klaim +<?= (int)$q['reward_qle'] ?> QLE</button>
                <?php else: ?>
                    <span class="small text-muted"><?= $q['is_completed'] ? 'Gabung faksi untuk klaim' : 'Sedang berlangsung' ?></span>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="pq-fv-sec border-bottom-0">
        <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
            <h6 class="fw-bold mb-0">Aktivitas FCP (<?= $analyticsDays ?> Hari)</h6>
            <span class="small text-muted">Paket <?= htmlspecialchars(strtoupper((string)$userPerks['tier'])) ?></span>
        </div>
        <?php if (empty($dailyBars)): ?>
        <div class="small text-muted">Belum ada data FCP harian tercatat.</div>
        <?php else:
            $maxFcp = max(1, max(array_map(static fn(array $r): int => (int)$r['fcp'], $dailyBars)));
        ?>
        <div class="d-flex align-items-end gap-2 pt-3" style="height:130px;overflow-x:auto;">
            <?php foreach ($dailyBars as $bar):
                $h = max(4, (int)round(((int)$bar['fcp'] / $maxFcp) * 84));
            ?>
            <div class="pq-bar-col" title="<?= htmlspecialchars((string)$bar['date_key']) ?>: <?= (int)$bar['fcp'] ?> FCP">
                <span style="font-size:.66rem;font-weight:600;color:#52525b;"><?= (int)$bar['fcp'] ?></span>
                <div class="pq-bar-fill" style="height:<?= $h ?>px;"></div>
                <span style="font-size:.64rem;color:#71717a;"><?= htmlspecialchars(substr((string)$bar['date_key'], 5)) ?></span>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <div class="pq-card p-3 mt-3">
        <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
            <h6 class="fw-bold mb-0"><i class="bi bi-trophy me-1"></i>Lemari Trofi Mingguan</h6>
            <span class="small text-muted"><?= count($trophies) ?> trofi</span>
        </div>
        <?php if (empty($trophies)): ?>
        <div class="small text-muted">Belum ada trofi mingguan. Capai Top 3 mingguan saat tutup buku otomatis untuk mengukir trofi dan hadiah QLE anggota aktif!</div>
        <?php else: ?>
        <div class="row g-2">
            <?php foreach ($trophies as $tr):
                $rk = (int)$tr['rank_pos'];
                $rkBg = $rk === 1 ? '#fef3c7' : ($rk === 2 ? '#f4f4f5' : '#ffedd5');
                $rkColor = $rk === 1 ? '#92400e' : ($rk === 2 ? '#3f3f46' : '#9a3412');
            ?>
            <div class="col-12 col-md-6">
                <div class="d-flex align-items-center justify-content-between gap-2 p-2 rounded-3" style="border:1px solid var(--border-color,#e4e4e7);background:#fafafa;">
                    <div class="d-flex align-items-center gap-2 min-w-0">
                        <span class="d-inline-flex align-items-center justify-content-center rounded-2 fw-bold flex-shrink-0" style="width:32px;height:32px;font-size:.78rem;background:<?= $rkBg ?>;color:<?= $rkColor ?>;">#<?= $rk ?></span>
                        <div class="min-w-0">
                            <div class="fw-semibold text-truncate" style="font-size:.84rem;"><?= htmlspecialchars((string)$tr['title']) ?></div>
                            <div class="small text-muted" style="font-size:.74rem;"><?= htmlspecialchars((string)$tr['period_key']) ?> · Divisi <?= htmlspecialchars((string)$tr['division']) ?></div>
                        </div>
                    </div>
                    <div class="text-end flex-shrink-0">
                        <div class="fw-bold" style="font-size:.82rem;font-variant-numeric:tabular-nums;"><?= number_format((int)$tr['weighted_score']) ?> pts</div>
                        <div class="small text-muted" style="font-size:.7rem;"><?= (int)$tr['active_members'] ?> aktif</div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <?php elseif ($activeTab === 'members'): ?>
    <div class="pq-fv-sec border-bottom-0">
        <?php if (!$isMemberOrAdmin): ?>
        <div class="mb-3 px-3 py-2 border rounded-3 small text-muted" style="border-color:#e4e4e7!important;background:#fafafa;">
            <i class="bi bi-lock me-1"></i> Belum bergabung dengan faksi ini — saat ini kamu hanya dapat melihat daftar anggota. Gabung untuk membuka Chat, Feed, dan Misi FCP.
        </div>
        <?php endif; ?>
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <h6 class="fw-bold mb-0">Anggota (<?= number_format((int)$faction['member_count']) ?>)</h6>
            <input type="search" id="memberSearchInput" class="pq-composer-input" style="max-width:240px;flex:0 1 240px;" placeholder="Cari username...">
        </div>
        <div id="memberListContainer"></div>
        <div class="d-flex justify-content-between align-items-center mt-3 pt-2 border-top" style="border-color:#f4f4f5!important;">
            <button type="button" id="memberPrevBtn" class="pq-btn-min">Sebelumnya</button>
            <span id="memberPageLabel" class="small text-muted">Halaman 1</span>
            <button type="button" id="memberNextBtn" class="pq-btn-min">Berikutnya</button>
        </div>
    </div>

    <?php elseif ($activeTab === 'settings' && $showSettingsTab): ?>
    <?php if ($canManageRoles): ?>
    <div class="pq-fv-sec">
        <h6 class="fw-bold mb-1">Role &amp; Perizinan</h6>
        <div class="small text-muted mb-3">Atur role khusus beserta izin granular chat, moderasi, topic, atau misi.</div>

        <form id="saveRoleForm" class="p-3 border rounded-3 mb-3" style="border-color:#e4e4e7!important;background:#fafafa;">
            <input type="hidden" name="role_id" id="srRoleId" value="0">
            <div class="row g-2 mb-2">
                <div class="col-12 col-sm-5">
                    <label class="form-label small fw-bold">Nama Role</label>
                    <input type="text" name="name" id="srName" class="form-control form-control-sm" required maxlength="28" placeholder="Misal: Strategist">
                </div>
                <div class="col-6 col-sm-3">
                    <label class="form-label small fw-bold">Warna Solid</label>
                    <input type="color" name="badge_color" id="srColor" class="form-control form-control-sm form-control-color w-100" value="#0f766e">
                </div>
                <div class="col-6 col-sm-4">
                    <label class="form-label small fw-bold">Prioritas (11–95)</label>
                    <input type="number" name="priority" id="srPriority" class="form-control form-control-sm" min="11" max="95" value="50">
                </div>
            </div>
            <div class="small fw-bold mb-1">Perizinan:</div>
            <div class="row g-1 mb-3">
                <?php foreach ($permCatalog as $pkKey => $pkLabel): ?>
                <div class="col-12 col-md-6">
                    <label class="form-check-label small d-flex align-items-center gap-2">
                        <input type="checkbox" class="form-check-input js-role-perm" name="perm_<?= htmlspecialchars($pkKey) ?>" value="<?= htmlspecialchars($pkKey) ?>">
                        <span><?= htmlspecialchars($pkLabel) ?></span>
                    </label>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="d-flex gap-2">
                <button type="submit" class="pq-btn-min primary">Simpan Role</button>
                <button type="button" id="resetRoleFormBtn" class="pq-btn-min">Reset</button>
            </div>
        </form>

        <div>
            <?php foreach ($roles as $r):
                $enabledPerms = array_keys(array_filter($r['permissions']));
            ?>
            <div class="pq-fv-row d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="pq-fv-role-chip">
                        <span class="pq-fv-role-dot" style="background:<?= htmlspecialchars(sanitizeSolidHexColor((string)$r['badge_color'])) ?>;"></span>
                        <?= htmlspecialchars((string)$r['name']) ?>
                    </span>
                    <span class="small text-muted">Prioritas <?= (int)$r['priority'] ?> · <?= count($enabledPerms) ?> izin</span>
                </div>
                <div class="d-flex gap-1">
                    <?php if ((string)$r['role_key'] !== 'leader'): ?>
                    <button type="button" class="pq-btn-min py-1 px-2 js-edit-role" data-role='<?= htmlspecialchars(json_encode($r), ENT_QUOTES, 'UTF-8') ?>'>Edit</button>
                    <?php endif; ?>
                    <?php if ((int)$r['is_system'] === 0): ?>
                    <button type="button" class="pq-btn-min danger py-1 px-2 js-delete-role" data-role-id="<?= (int)$r['id'] ?>">Hapus</button>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($canManageTopics): ?>
    <div class="pq-fv-sec">
        <h6 class="fw-bold mb-2">Tambah Topic Chat</h6>
        <form id="createTopicForm" class="row g-2 align-items-end">
            <div class="col-12 col-sm-4"><label class="small fw-bold">Judul Topic</label><input type="text" name="title" class="form-control form-control-sm" required maxlength="30" placeholder="Misal: Kuliner"></div>
            <div class="col-12 col-sm-4"><label class="small fw-bold">Deskripsi</label><input type="text" name="description" class="form-control form-control-sm" maxlength="120" placeholder="Deskripsi singkat"></div>
            <div class="col-6 col-sm-2"><label class="small fw-bold">Slow (dtk)</label><input type="number" name="slow_mode_sec" class="form-control form-control-sm" min="0" max="120" value="0"></div>
            <div class="col-6 col-sm-2"><label class="small d-block mb-1"><input type="checkbox" name="is_readonly" value="1"> Read-Only</label><button type="submit" class="pq-btn-min primary w-100">Tambah</button></div>
        </form>
    </div>
    <?php endif; ?>

    <?php if ($canManageQuests): ?>
    <div class="pq-fv-sec">
        <h6 class="fw-bold mb-2">Misi Internal Mingguan</h6>
        <form id="createQuestForm" class="row g-2 align-items-end">
            <div class="col-12 col-sm-5"><label class="small fw-bold">Judul Misi</label><input type="text" name="title" class="form-control form-control-sm" required maxlength="60" placeholder="Target FCP Minggu Ini"></div>
            <div class="col-6 col-sm-4"><label class="small fw-bold">Target FCP</label><input type="number" name="target_value" class="form-control form-control-sm" min="100" max="500000" value="1000"></div>
            <div class="col-6 col-sm-3"><button type="submit" class="pq-btn-min primary w-100">Buat Misi</button></div>
        </form>
    </div>
    <?php endif; ?>

    <?php if ($canEditBranding): ?>
    <div class="pq-fv-sec border-bottom-0">
        <h6 class="fw-bold mb-2">Identitas Solid Faksi</h6>
        <form id="updateBrandingForm" class="row g-2 align-items-end">
            <div class="col-6 col-sm-2"><label class="small fw-bold">Warna</label><input type="color" name="accent_color" class="form-control form-control-sm form-control-color w-100" value="<?= htmlspecialchars($accentColor) ?>"></div>
            <div class="col-6 col-sm-3"><label class="small fw-bold">Emblem</label><select name="emblem_key" class="form-select form-select-sm"><?php foreach ($emblemCatalog as $ek => $el): ?><option value="<?= htmlspecialchars($ek) ?>" <?= $ek === $faction['emblem_key'] ? 'selected' : '' ?>><?= htmlspecialchars($el) ?></option><?php endforeach; ?></select></div>
            <div class="col-12 col-sm-5"><label class="small fw-bold">Deskripsi</label><input type="text" name="description" class="form-control form-control-sm" maxlength="300" value="<?= htmlspecialchars((string)$faction['description']) ?>"></div>
            <div class="col-12 col-sm-2"><button type="submit" class="pq-btn-min primary w-100">Simpan</button></div>
        </form>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>

<script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">
document.addEventListener('DOMContentLoaded', function() {
    var FACTION_ID = <?= $factionId ?>;
    var TOPIC_ID = <?= $activeTopicId ?>;
    var API_URL = '<?= $api_path ?>factions.php';
    var ROOT_PATH = '<?= $root_path ?>';
    var CAN_PIN = <?= $canPin ? 'true' : 'false' ?>;
    var CAN_DEL = <?= $canDeleteMsg ? 'true' : 'false' ?>;
    var CAN_MUTE = <?= $canMute ? 'true' : 'false' ?>;
    var CAN_KICK = <?= $canKick ? 'true' : 'false' ?>;
    var CAN_MANAGE_ROLES = <?= $canManageRoles ? 'true' : 'false' ?>;
    var IS_MEMBER = <?= $isMemberOrAdmin ? 'true' : 'false' ?>;
    var ROLES_LIST = <?= json_encode(array_map(static fn(array $r): array => ['id' => (int)$r['id'], 'name' => (string)$r['name']], $roles)) ?>;

    function postJson(payload) {
        payload.csrf_token = window.getCsrfToken();
        return fetch(API_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.getCsrfToken() },
            body: JSON.stringify(payload)
        }).then(function(r) { return r.json(); });
    }

    function esc(s) {
        var d = document.createElement('div');
        d.textContent = s == null ? '' : String(s);
        return d.innerHTML;
    }

    var btnJoin = document.getElementById('btnJoinFaction');
    if (btnJoin) btnJoin.addEventListener('click', function() {
        postJson({ action: 'join_faction', faction_id: FACTION_ID }).then(function(res) {
            if (res.success) location.reload(); else alert(res.error || 'Gagal.');
        });
    });
    var btnPrim = document.getElementById('btnSetPrimary');
    if (btnPrim) btnPrim.addEventListener('click', function() {
        postJson({ action: 'set_primary', faction_id: FACTION_ID }).then(function(res) {
            if (res.success) location.reload(); else alert(res.error || 'Gagal.');
        });
    });
    var btnLeave = document.getElementById('btnLeaveFaction');
    if (btnLeave) btnLeave.addEventListener('click', function() {
        if (!confirm('Keluar dari faksi ini?')) return;
        postJson({ action: 'leave_faction', faction_id: FACTION_ID }).then(function(res) {
            if (res.success) location.href = 'index.php'; else alert(res.error || 'Gagal.');
        });
    });

    var chatWin = document.getElementById('factionChatWindow');
    var INITIAL_ITEMS = <?= json_encode($initialMessages) ?>;
    var INITIAL_POLL_STATE = <?= json_encode($initialPollState) ?>;
    var lastMsgId = parseInt((INITIAL_POLL_STATE && INITIAL_POLL_STATE.max_id) || 0, 10) || 0;
    var lastPollSig = (INITIAL_POLL_STATE && INITIAL_POLL_STATE.sig) ? String(INITIAL_POLL_STATE.sig) : '0:0:0';
    var EMOJIS = ['👍', '❤️', '🔥', '🎯', '⚡'];

    function renderMessageNode(m) {
        var wrap = document.createElement('div');
        wrap.className = 'pq-msg-row' + (m.is_mine ? ' mine' : '');
        wrap.setAttribute('data-msg-id', m.id);

        var html = '<div class="pq-msg-head">';
        html += '<div class="pq-msg-author">' + m.avatar_html +
            '<strong class="small">@' + esc(m.username) + '</strong>' + m.badge_html +
            '<span class="pq-fv-role-chip"><span class="pq-fv-role-dot" style="background:' + esc(m.faction_role_color) + ';"></span>' + esc(m.faction_role_name) + '</span>' +
            (m.is_pinned ? '<span class="small text-muted">· Disematkan</span>' : '') +
            '</div><span class="pq-msg-time">' + esc(m.time_str) + '</span></div>';

        if (m.reply_to_id && m.reply_username) {
            html += '<div class="pq-reply-ref">Balas <strong>@' + esc(m.reply_username) + '</strong>: ' + esc((m.reply_message || '').slice(0, 70)) + '</div>';
        }
        if (m.message) {
            html += '<div class="pq-msg-body">' + esc(m.message) + '</div>';
        }
        if (m.image_url) {
            html += '<div class="mt-2"><img src="' + ROOT_PATH + esc(m.image_url) + '" alt="media" style="max-width:min(260px,100%);max-height:220px;border-radius:8px;object-fit:cover;"></div>';
        }
        if (m.sticker_url) {
            html += '<div class="mt-2"><img src="' + ROOT_PATH + esc(m.sticker_url) + '" alt="stiker" style="width:84px;height:84px;object-fit:contain;"></div>';
        }

        html += '<div class="pq-msg-foot">';
        (m.reactions || []).forEach(function(r) {
            if (r.count > 0) {
                var cls = 'pq-react-chip js-react-msg' + (r.mine ? ' active' : '');
                html += '<button type="button" class="' + cls + '" data-msg-id="' + m.id + '" data-emoji="' + esc(r.emoji) + '">' + esc(r.emoji) + ' ' + r.count + '</button>';
            }
        });

        html += '<button type="button" class="pq-msg-act js-toggle-react-tray" title="Reaksi"><i class="bi bi-emoji-smile"></i></button>';
        html += '<span class="pq-react-tray">';
        EMOJIS.forEach(function(em) {
            html += '<button type="button" class="pq-msg-act js-react-msg" data-msg-id="' + m.id + '" data-emoji="' + em + '">' + em + '</button>';
        });
        html += '</span>';

        if (IS_MEMBER) {
            html += '<button type="button" class="pq-msg-act js-reply-msg" data-msg-id="' + m.id + '" data-username="' + esc(m.username) + '" data-snippet="' + esc((m.message || 'Media').slice(0, 50)) + '" title="Balas"><i class="bi bi-reply"></i></button>';
        }
        if (CAN_PIN) {
            html += '<button type="button" class="pq-msg-act js-pin-msg" data-msg-id="' + m.id + '" title="Pin"><i class="bi bi-pin-angle"></i></button>';
        }
        if (CAN_DEL || m.is_mine) {
            html += '<button type="button" class="pq-msg-act text-danger js-del-msg" data-msg-id="' + m.id + '" title="Hapus"><i class="bi bi-trash3"></i></button>';
        }
        if (CAN_MUTE && !m.is_mine) {
            html += '<button type="button" class="pq-msg-act text-warning js-mute-user" data-user-id="' + m.user_id + '" title="Mute 10m"><i class="bi bi-volume-mute"></i></button>';
        }
        html += '</div>';
        wrap.innerHTML = html;
        return wrap;
    }

    function appendMessages(items, replace) {
        if (!chatWin) return;
        if (replace) chatWin.innerHTML = '';
        if (!items || !items.length) return;
        var prevScrollTop = chatWin.scrollTop;
        items.forEach(function(m) {
            if (!chatWin.querySelector('[data-msg-id="' + m.id + '"]')) {
                chatWin.appendChild(renderMessageNode(m));
            }
            if (m.id > lastMsgId) lastMsgId = m.id;
        });
        if (replace && prevScrollTop > 0) {
            chatWin.scrollTop = prevScrollTop;
        } else {
            chatWin.scrollTop = chatWin.scrollHeight;
        }
    }

    var pollTimerId = null;
    var pollInFlight = false;
    var lastActivityAt = Date.now();

    function nextAdaptiveInterval() {
        var idleMs = Date.now() - lastActivityAt;
        if (idleMs < 20000) return 2500;
        if (idleMs < 60000) return 5000;
        return 10000;
    }

    function scheduleNextPoll(delayMs) {
        if (!chatWin || document.hidden) return;
        if (pollTimerId) clearTimeout(pollTimerId);
        pollTimerId = setTimeout(function() {
            pollChatOnce(false);
        }, typeof delayMs === 'number' ? delayMs : nextAdaptiveInterval());
    }

    function pollChatOnce(forceResetSince) {
        if (!chatWin || pollInFlight || document.hidden) return;
        pollInFlight = true;
        if (pollTimerId) {
            clearTimeout(pollTimerId);
            pollTimerId = null;
        }
        var sinceParam = forceResetSince ? 0 : lastMsgId;
        var url = API_URL + '?action=poll_messages&faction_id=' + FACTION_ID + '&topic_id=' + TOPIC_ID + '&since_id=' + sinceParam + '&sig=' + encodeURIComponent(lastPollSig);
        fetch(url)
            .then(function(r) { return r.json(); })
            .then(function(res) {
                if (!res || !res.success) return;
                if (typeof res.max_id === 'number' && res.max_id > lastMsgId) {
                    lastMsgId = res.max_id;
                }
                if (res.sig) {
                    lastPollSig = String(res.sig);
                }
                if (res.unchanged) {
                    return;
                }
                lastActivityAt = Date.now();
                if (forceResetSince || res.refresh_reactions) {
                    appendMessages(res.items || [], true);
                } else if (res.items && res.items.length) {
                    appendMessages(res.items, false);
                }
            })
            .catch(function() {})
            .finally(function() {
                pollInFlight = false;
                scheduleNextPoll();
            });
    }

    if (chatWin) {
        if (INITIAL_ITEMS.length) appendMessages(INITIAL_ITEMS, true);
        scheduleNextPoll(2500);

        document.addEventListener('visibilitychange', function() {
            if (document.hidden) {
                if (pollTimerId) {
                    clearTimeout(pollTimerId);
                    pollTimerId = null;
                }
            } else {
                lastActivityAt = Date.now();
                pollChatOnce(false);
            }
        });
        window.addEventListener('focus', function() {
            if (!document.hidden) {
                lastActivityAt = Date.now();
                pollChatOnce(false);
            }
        });

        chatWin.addEventListener('click', function(e) {
            var tog = e.target.closest('.js-toggle-react-tray');
            if (tog) {
                var tray = tog.nextElementSibling;
                if (tray && tray.classList.contains('pq-react-tray')) {
                    tray.classList.toggle('open');
                }
                return;
            }
            var rb = e.target.closest('.js-react-msg');
            if (rb) {
                postJson({
                    action: 'toggle_reaction',
                    faction_id: FACTION_ID,
                    message_id: parseInt(rb.getAttribute('data-msg-id'), 10),
                    emoji: rb.getAttribute('data-emoji')
                }).then(function(res) {
                    if (res.success) {
                        lastActivityAt = Date.now();
                        pollChatOnce(true);
                    }
                });
                return;
            }
            var rep = e.target.closest('.js-reply-msg');
            if (rep) {
                document.getElementById('replyToIdInput').value = rep.getAttribute('data-msg-id');
                document.getElementById('replyPreviewText').textContent = 'Membalas @' + rep.getAttribute('data-username') + ': ' + rep.getAttribute('data-snippet');
                var bar = document.getElementById('replyPreviewBar');
                bar.classList.remove('d-none');
                bar.classList.add('d-flex');
                return;
            }
            var pin = e.target.closest('.js-pin-msg');
            if (pin) {
                postJson({ action: 'pin_message', faction_id: FACTION_ID, message_id: parseInt(pin.getAttribute('data-msg-id'), 10) }).then(function(r) {
                    if (r.success) location.reload(); else alert(r.error || 'Gagal.');
                });
                return;
            }
            var del = e.target.closest('.js-del-msg');
            if (del) {
                postJson({ action: 'delete_message', faction_id: FACTION_ID, message_id: parseInt(del.getAttribute('data-msg-id'), 10) }).then(function(r) {
                    if (r.success) {
                        var node = chatWin.querySelector('[data-msg-id="' + del.getAttribute('data-msg-id') + '"]');
                        if (node) node.remove();
                    } else alert(r.error || 'Gagal.');
                });
                return;
            }
            var mt = e.target.closest('.js-mute-user');
            if (mt) {
                postJson({ action: 'mute_member', faction_id: FACTION_ID, target_user_id: parseInt(mt.getAttribute('data-user-id'), 10), minutes: 10 }).then(function(r) {
                    alert(r.success ? 'Anggota di-mute 10 menit.' : (r.error || 'Gagal.'));
                });
            }
        });
    }

    var cancelReplyBtn = document.getElementById('cancelReplyBtn');
    if (cancelReplyBtn) cancelReplyBtn.addEventListener('click', function() {
        document.getElementById('replyToIdInput').value = '0';
        var bar = document.getElementById('replyPreviewBar');
        bar.classList.add('d-none');
        bar.classList.remove('d-flex');
    });

    var toggleStk = document.getElementById('toggleStickerTrayBtn');
    var stkTray = document.getElementById('factionStickerTray');
    if (toggleStk && stkTray) toggleStk.addEventListener('click', function() {
        stkTray.classList.toggle('d-none');
    });

    document.querySelectorAll('.js-pick-sticker').forEach(function(b) {
        b.addEventListener('click', function() {
            document.getElementById('stickerPathInput').value = b.getAttribute('data-path') || '';
            var note = document.getElementById('selectedMediaNote');
            note.textContent = 'Stiker siap dikirim.';
            note.classList.remove('d-none');
            if (stkTray) stkTray.classList.add('d-none');
        });
    });

    var imgInp = document.getElementById('chatImageInput');
    if (imgInp) imgInp.addEventListener('change', function() {
        if (imgInp.files && imgInp.files[0]) {
            var note = document.getElementById('selectedMediaNote');
            note.textContent = 'Gambar: ' + imgInp.files[0].name;
            note.classList.remove('d-none');
        }
    });

    var chatForm = document.getElementById('factionChatForm');
    if (chatForm) chatForm.addEventListener('submit', function(e) {
        e.preventDefault();
        var fd = new FormData(chatForm);
        fd.append('action', 'send_message');
        fd.append('faction_id', String(FACTION_ID));
        fd.append('topic_id', String(TOPIC_ID));
        fd.append('csrf_token', window.getCsrfToken());
        fetch(API_URL, {
            method: 'POST',
            headers: { 'X-CSRF-Token': window.getCsrfToken() },
            body: fd
        }).then(function(r) { return r.json(); }).then(function(res) {
            if (!res.success) {
                alert(res.error || 'Gagal mengirim pesan.');
                return;
            }
            chatForm.reset();
            document.getElementById('replyToIdInput').value = '0';
            document.getElementById('stickerPathInput').value = '';
            document.getElementById('replyPreviewBar').classList.add('d-none');
            document.getElementById('selectedMediaNote').classList.add('d-none');
            lastActivityAt = Date.now();
            pollChatOnce(false);
        });
    });

    document.querySelectorAll('.js-claim-fquest').forEach(function(btn) {
        btn.addEventListener('click', function() {
            postJson({ action: 'claim_quest', faction_id: FACTION_ID, quest_key: btn.getAttribute('data-quest-key') }).then(function(res) {
                if (res.success) location.reload(); else alert(res.error || 'Gagal klaim.');
            });
        });
    });
    document.querySelectorAll('.js-toggle-shoutout').forEach(function(btn) {
        btn.addEventListener('click', function() {
            postJson({ action: 'toggle_shoutout', faction_id: FACTION_ID, post_id: parseInt(btn.getAttribute('data-post-id'), 10) }).then(function(res) {
                if (res.success) location.reload(); else alert(res.error || 'Gagal.');
            });
        });
    });

    var memWrap = document.getElementById('memberListContainer');
    var memPage = 1;
    function loadMembers() {
        if (!memWrap) return;
        var q = (document.getElementById('memberSearchInput') || {}).value || '';
        fetch(API_URL + '?action=members&faction_id=' + FACTION_ID + '&page=' + memPage + '&q=' + encodeURIComponent(q))
            .then(function(r) { return r.json(); })
            .then(function(res) {
                if (!res.success) return;
                memWrap.innerHTML = '';
                document.getElementById('memberPageLabel').textContent = 'Halaman ' + memPage;
                if (!res.members.length) {
                    memWrap.innerHTML = '<div class="small text-muted text-center py-4">Tidak ada anggota ditemukan.</div>';
                    return;
                }
                res.members.forEach(function(m) {
                    var row = document.createElement('div');
                    row.className = 'pq-fv-row d-flex justify-content-between align-items-center flex-wrap gap-2';
                    var opts = '';
                    if (CAN_MANAGE_ROLES) {
                        opts = '<select class="form-select form-select-sm js-assign-role" data-user-id="' + m.user_id + '" style="width:auto;">';
                        ROLES_LIST.forEach(function(rl) {
                            opts += '<option value="' + rl.id + '"' + (rl.id == m.role_id ? ' selected' : '') + '>' + esc(rl.name) + '</option>';
                        });
                        opts += '</select>';
                    }
                    var kickBtn = CAN_KICK ? '<button type="button" class="pq-btn-min danger py-1 px-2 js-kick-member" data-user-id="' + m.user_id + '">Kick</button>' : '';
                    row.innerHTML = '<div class="d-flex align-items-center gap-2 flex-wrap">' +
                        '<a href="' + ROOT_PATH + 'profile/' + encodeURIComponent(m.username) + '" class="fw-bold text-dark text-decoration-none small">@' + esc(m.username) + '</a>' +
                        '<span class="pq-fv-role-chip"><span class="pq-fv-role-dot" style="background:' + esc(m.badge_color) + ';"></span>' + esc(m.role_name) + '</span>' +
                        '<span class="small text-muted" style="font-variant-numeric:tabular-nums;">' + m.week_fcp + ' FCP</span></div>' +
                        '<div class="d-flex gap-1 align-items-center">' + opts + kickBtn + '</div>';
                    memWrap.appendChild(row);
                });
            });
    }
    if (memWrap) {
        loadMembers();
        var ms = document.getElementById('memberSearchInput');
        if (ms) ms.addEventListener('input', function() { memPage = 1; loadMembers(); });
        document.getElementById('memberPrevBtn').addEventListener('click', function() { if (memPage > 1) { memPage--; loadMembers(); } });
        document.getElementById('memberNextBtn').addEventListener('click', function() { memPage++; loadMembers(); });
        memWrap.addEventListener('change', function(e) {
            if (e.target.classList.contains('js-assign-role')) {
                postJson({
                    action: 'assign_role',
                    faction_id: FACTION_ID,
                    target_user_id: parseInt(e.target.getAttribute('data-user-id'), 10),
                    role_id: parseInt(e.target.value, 10)
                }).then(function(res) { if (!res.success) { alert(res.error || 'Gagal.'); } loadMembers(); });
            }
        });
        memWrap.addEventListener('click', function(e) {
            var kb = e.target.closest('.js-kick-member');
            if (kb && confirm('Keluarkan anggota ini?')) {
                postJson({ action: 'kick_member', faction_id: FACTION_ID, target_user_id: parseInt(kb.getAttribute('data-user-id'), 10) })
                    .then(function(res) { if (res.success) loadMembers(); else alert(res.error || 'Gagal.'); });
            }
        });
    }

    var roleForm = document.getElementById('saveRoleForm');
    if (roleForm) {
        roleForm.addEventListener('submit', function(e) {
            e.preventDefault();
            var perms = {};
            roleForm.querySelectorAll('.js-role-perm').forEach(function(cb) {
                perms[cb.value] = cb.checked;
            });
            postJson({
                action: 'save_role',
                faction_id: FACTION_ID,
                role_id: parseInt(document.getElementById('srRoleId').value || '0', 10),
                name: document.getElementById('srName').value,
                badge_color: document.getElementById('srColor').value,
                priority: parseInt(document.getElementById('srPriority').value || '50', 10),
                permissions: perms
            }).then(function(res) {
                if (res.success) location.reload(); else alert(res.error || 'Gagal simpan role.');
            });
        });
        document.getElementById('resetRoleFormBtn').addEventListener('click', function() {
            document.getElementById('srRoleId').value = '0';
            roleForm.reset();
        });
        document.querySelectorAll('.js-edit-role').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var r = JSON.parse(btn.getAttribute('data-role'));
                document.getElementById('srRoleId').value = r.id;
                document.getElementById('srName').value = r.name;
                document.getElementById('srColor').value = r.badge_color;
                document.getElementById('srPriority').value = r.priority;
                roleForm.querySelectorAll('.js-role-perm').forEach(function(cb) {
                    cb.checked = !!(r.permissions && r.permissions[cb.value]);
                });
            });
        });
        document.querySelectorAll('.js-delete-role').forEach(function(btn) {
            btn.addEventListener('click', function() {
                if (!confirm('Hapus custom role ini?')) return;
                postJson({ action: 'delete_role', faction_id: FACTION_ID, role_id: parseInt(btn.getAttribute('data-role-id'), 10) })
                    .then(function(res) { if (res.success) location.reload(); else alert(res.error || 'Gagal.'); });
            });
        });
    }

    var topicForm = document.getElementById('createTopicForm');
    if (topicForm) topicForm.addEventListener('submit', function(e) {
        e.preventDefault();
        var fd = new FormData(topicForm);
        postJson({
            action: 'create_topic',
            faction_id: FACTION_ID,
            title: fd.get('title'),
            description: fd.get('description'),
            slow_mode_sec: parseInt(fd.get('slow_mode_sec') || '0', 10),
            is_readonly: fd.get('is_readonly') ? 1 : 0
        }).then(function(res) { if (res.success) location.reload(); else alert(res.error || 'Gagal.'); });
    });

    var questForm = document.getElementById('createQuestForm');
    if (questForm) questForm.addEventListener('submit', function(e) {
        e.preventDefault();
        var fd = new FormData(questForm);
        postJson({
            action: 'create_quest',
            faction_id: FACTION_ID,
            title: fd.get('title'),
            target_value: parseInt(fd.get('target_value') || '1000', 10)
        }).then(function(res) { if (res.success) location.reload(); else alert(res.error || 'Gagal.'); });
    });

    var brandForm = document.getElementById('updateBrandingForm');
    if (brandForm) brandForm.addEventListener('submit', function(e) {
        e.preventDefault();
        var fd = new FormData(brandForm);
        postJson({
            action: 'update_branding',
            faction_id: FACTION_ID,
            accent_color: fd.get('accent_color'),
            emblem_key: fd.get('emblem_key'),
            description: fd.get('description')
        }).then(function(res) { if (res.success) location.reload(); else alert(res.error || 'Gagal.'); });
    });
});
</script>

<?php require '../includes/footer.php'; ?>
