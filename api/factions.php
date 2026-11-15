<?php

declare(strict_types=1);

require '../includes/config.php';
require '../includes/functions.php';
require '../includes/stiker_config.php';

header('Content-Type: application/json; charset=utf-8');
ensureFactionSchema($db);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $action = trim((string)($_GET['action'] ?? ''));
    $viewerId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;

    if ($action === 'poll_messages') {
        $factionId = (int)($_GET['faction_id'] ?? 0);
        $topicId = (int)($_GET['topic_id'] ?? 0);
        $sinceId = max(0, (int)($_GET['since_id'] ?? 0));
        $clientSig = trim((string)($_GET['sig'] ?? ''));
        if ($factionId <= 0 || $topicId <= 0) {
            jsonResponse(['success' => false, 'error' => 'Parameter tidak valid.'], 400);
        }
        $canViewChat = $viewerId > 0 && (getUserFactionMembership($db, $factionId, $viewerId) !== null || isSiteAdminUser($db, $viewerId));
        if (!$canViewChat) {
            jsonResponse(['success' => false, 'error' => 'Gabung faksi terlebih dahulu untuk mengakses chat.'], 403);
        }
        $pollState = getFactionTopicPollState($db, $factionId, $topicId);
        $maxId = (int)$pollState['max_id'];
        $topicSig = (string)$pollState['sig'];
        if ($sinceId > 0 && $maxId <= $sinceId && ($clientSig === '' || $clientSig === $topicSig)) {
            jsonResponse([
                'success' => true,
                'unchanged' => true,
                'items' => [],
                'sig' => $topicSig,
                'max_id' => $maxId,
            ]);
        }
        $refreshReactions = ($sinceId > 0 && $maxId <= $sinceId && $clientSig !== '' && $clientSig !== $topicSig);
        $fetchSince = $refreshReactions ? 0 : $sinceId;
        $items = fetchFactionMessages($db, $factionId, $topicId, $fetchSince, 60, $viewerId);
        $pinStmt = $db->prepare('
            SELECT fm.id, fm.message, u.username
            FROM faction_messages fm
            JOIN users u ON fm.user_id = u.id
            WHERE fm.faction_id = :fid AND fm.topic_id = :tid AND fm.is_pinned = 1 AND fm.is_deleted = 0
            ORDER BY fm.id DESC LIMIT 1
        ');
        $pinStmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
        $pinStmt->bindValue(':tid', $topicId, SQLITE3_INTEGER);
        $pinned = $pinStmt->execute()->fetchArray(SQLITE3_ASSOC) ?: null;
        jsonResponse([
            'success' => true,
            'unchanged' => false,
            'refresh_reactions' => $refreshReactions,
            'items' => $items,
            'pinned' => $pinned,
            'sig' => $topicSig,
            'max_id' => $maxId,
        ]);
    }

    if ($action === 'members') {
        $factionId = (int)($_GET['faction_id'] ?? 0);
        $q = trim((string)($_GET['q'] ?? ''));
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 20;
        $offset = ($page - 1) * $perPage;
        $pk = getFactionPeriodKey();

        $like = '%' . $q . '%';
        $stmt = $db->prepare('
            SELECT fm.user_id, fm.role_id, fm.is_primary, fm.muted_until, fm.joined_at,
                   u.username, u.avatar_url, u.role AS site_role, COALESCE(u.ql_level, 1) AS ql_level,
                   fr.name AS role_name, fr.badge_color, fr.role_key, fr.priority,
                   COALESCE(ups.total_fcp, 0) AS week_fcp,
                   COALESCE(ups.checkin_days, 0) AS checkin_days
            FROM faction_members fm
            JOIN users u ON fm.user_id = u.id
            JOIN faction_roles fr ON fm.role_id = fr.id
            LEFT JOIN faction_user_period_stats ups ON ups.period_key = :pk AND ups.faction_id = fm.faction_id AND ups.user_id = fm.user_id
            WHERE fm.faction_id = :fid AND (:q = "" OR u.username LIKE :likeq)
            ORDER BY fr.priority DESC, week_fcp DESC, fm.joined_at ASC
            LIMIT :lim OFFSET :off
        ');
        $stmt->bindValue(':pk', $pk, SQLITE3_TEXT);
        $stmt->bindValue(':fid', $factionId, SQLITE3_INTEGER);
        $stmt->bindValue(':q', $q, SQLITE3_TEXT);
        $stmt->bindValue(':likeq', $like, SQLITE3_TEXT);
        $stmt->bindValue(':lim', $perPage, SQLITE3_INTEGER);
        $stmt->bindValue(':off', $offset, SQLITE3_INTEGER);
        $res = $stmt->execute();
        $members = [];
        while ($res && ($row = $res->fetchArray(SQLITE3_ASSOC))) {
            $members[] = $row;
        }
        jsonResponse(['success' => true, 'members' => $members, 'page' => $page]);
    }

    jsonResponse(['success' => false, 'error' => 'Aksi GET tidak dikenal.'], 400);
}

requirePostMethod();
$jsonPayload = readJsonInput();
$uid = requireAuthUser();
requireCsrfRequest($jsonPayload);

$actStmt = $db->prepare('SELECT is_active FROM users WHERE id = :id LIMIT 1');
$actStmt->bindValue(':id', $uid, SQLITE3_INTEGER);
$actRow = $actStmt->execute()->fetchArray(SQLITE3_NUM);
if (!$actRow || (int)$actRow[0] !== 1) {
    jsonResponse(['success' => false, 'error' => 'Akun sedang tidak aktif.'], 403);
}

$data = is_array($jsonPayload) ? $jsonPayload : $_POST;
$action = trim((string)($data['action'] ?? ''));

switch ($action) {
    case 'create_faction':
        $res = createFaction($db, $uid, $data);
        jsonResponse($res, !empty($res['success']) ? 200 : (int)($res['http'] ?? 400));

    case 'join_faction':
        $fid = (int)($data['faction_id'] ?? 0);
        $makePrimary = !empty($data['make_primary']);
        $res = joinFaction($db, $fid, $uid, $makePrimary);
        jsonResponse($res, !empty($res['success']) ? 200 : 400);

    case 'set_primary':
        $fid = (int)($data['faction_id'] ?? 0);
        $res = setPrimaryFaction($db, $fid, $uid);
        jsonResponse($res, !empty($res['success']) ? 200 : 400);

    case 'leave_faction':
        $fid = (int)($data['faction_id'] ?? 0);
        $res = leaveFaction($db, $fid, $uid);
        jsonResponse($res, !empty($res['success']) ? 200 : 400);

    case 'send_message':
        $fid = (int)($data['faction_id'] ?? 0);
        $tid = (int)($data['topic_id'] ?? 0);
        $res = postFactionMessage($db, $stiker_db ?? null, $fid, $tid, $uid, $data, $_FILES);
        jsonResponse($res, !empty($res['success']) ? 200 : (int)($res['http'] ?? 400));

    case 'toggle_reaction':
        $fid = (int)($data['faction_id'] ?? 0);
        $mid = (int)($data['message_id'] ?? 0);
        $emoji = (string)($data['emoji'] ?? '');
        $res = toggleFactionMessageReaction($db, $fid, $mid, $uid, $emoji);
        jsonResponse($res, !empty($res['success']) ? 200 : (int)($res['http'] ?? 400));

    case 'pin_message':
        $fid = (int)($data['faction_id'] ?? 0);
        $mid = (int)($data['message_id'] ?? 0);
        if (!factionUserHasPermission($db, $fid, $uid, 'pin_message')) {
            jsonResponse(['success' => false, 'error' => 'Tidak memiliki izin pin pesan.'], 403);
        }
        $mStmt = $db->prepare('SELECT is_pinned FROM faction_messages WHERE id = :mid AND faction_id = :fid AND is_deleted = 0 LIMIT 1');
        $mStmt->bindValue(':mid', $mid, SQLITE3_INTEGER);
        $mStmt->bindValue(':fid', $fid, SQLITE3_INTEGER);
        $mRow = $mStmt->execute()->fetchArray(SQLITE3_NUM);
        if (!$mRow) {
            jsonResponse(['success' => false, 'error' => 'Pesan tidak ditemukan.'], 404);
        }
        $nextPin = ((int)$mRow[0] === 1) ? 0 : 1;
        $upd = $db->prepare('UPDATE faction_messages SET is_pinned = :p, pinned_by = :pb WHERE id = :mid AND faction_id = :fid');
        $upd->bindValue(':p', $nextPin, SQLITE3_INTEGER);
        $upd->bindValue(':pb', $uid, SQLITE3_INTEGER);
        $upd->bindValue(':mid', $mid, SQLITE3_INTEGER);
        $upd->bindValue(':fid', $fid, SQLITE3_INTEGER);
        $upd->execute();
        jsonResponse(['success' => true, 'is_pinned' => ($nextPin === 1)]);

    case 'delete_message':
        $fid = (int)($data['faction_id'] ?? 0);
        $mid = (int)($data['message_id'] ?? 0);
        $mStmt = $db->prepare('SELECT user_id FROM faction_messages WHERE id = :mid AND faction_id = :fid AND is_deleted = 0 LIMIT 1');
        $mStmt->bindValue(':mid', $mid, SQLITE3_INTEGER);
        $mStmt->bindValue(':fid', $factionId = $fid, SQLITE3_INTEGER);
        $mRow = $mStmt->execute()->fetchArray(SQLITE3_NUM);
        if (!$mRow) {
            jsonResponse(['success' => false, 'error' => 'Pesan tidak ditemukan.'], 404);
        }
        $ownerId = (int)$mRow[0];
        if ($ownerId !== $uid && !factionUserHasPermission($db, $fid, $uid, 'delete_message')) {
            jsonResponse(['success' => false, 'error' => 'Tidak memiliki izin menghapus pesan ini.'], 403);
        }
        $del = $db->prepare('UPDATE faction_messages SET is_deleted = 1 WHERE id = :mid AND faction_id = :fid');
        $del->bindValue(':mid', $mid, SQLITE3_INTEGER);
        $del->bindValue(':fid', $fid, SQLITE3_INTEGER);
        $del->execute();
        jsonResponse(['success' => true]);

    case 'mute_member':
        $fid = (int)($data['faction_id'] ?? 0);
        $targetUid = (int)($data['target_user_id'] ?? 0);
        $minutes = max(0, min(10080, (int)($data['minutes'] ?? 10)));
        if (!factionUserHasPermission($db, $fid, $uid, 'mute_member')) {
            jsonResponse(['success' => false, 'error' => 'Tidak memiliki izin mute anggota.'], 403);
        }
        $faction = getFactionById($db, $fid);
        if ($faction && (int)$faction['owner_id'] === $targetUid) {
            jsonResponse(['success' => false, 'error' => 'Pemilik faksi tidak bisa di-mute.'], 403);
        }
        $mutedUntil = $minutes > 0 ? gmdate('Y-m-d H:i:s', time() + ($minutes * 60)) : null;
        $upd = $db->prepare('UPDATE faction_members SET muted_until = :mu WHERE faction_id = :fid AND user_id = :uid');
        if ($mutedUntil === null) {
            $upd->bindValue(':mu', null, SQLITE3_NULL);
        } else {
            $upd->bindValue(':mu', $mutedUntil, SQLITE3_TEXT);
        }
        $upd->bindValue(':fid', $fid, SQLITE3_INTEGER);
        $upd->bindValue(':uid', $targetUid, SQLITE3_INTEGER);
        $upd->execute();
        jsonResponse(['success' => true, 'muted_until' => $mutedUntil]);

    case 'kick_member':
        $fid = (int)($data['faction_id'] ?? 0);
        $targetUid = (int)($data['target_user_id'] ?? 0);
        if (!factionUserHasPermission($db, $fid, $uid, 'kick_member')) {
            jsonResponse(['success' => false, 'error' => 'Tidak memiliki izin mengeluarkan anggota.'], 403);
        }
        $faction = getFactionById($db, $fid);
        if ($faction && (int)$faction['owner_id'] === $targetUid) {
            jsonResponse(['success' => false, 'error' => 'Pemilik faksi tidak bisa dikeluarkan.'], 403);
        }
        $del = $db->prepare('DELETE FROM faction_members WHERE faction_id = :fid AND user_id = :uid');
        $del->bindValue(':fid', $fid, SQLITE3_INTEGER);
        $del->bindValue(':uid', $targetUid, SQLITE3_INTEGER);
        $del->execute();
        jsonResponse(['success' => true]);

    case 'save_role':
        $fid = (int)($data['faction_id'] ?? 0);
        $res = saveFactionCustomRole($db, $fid, $uid, $data);
        jsonResponse($res, !empty($res['success']) ? 200 : 400);

    case 'delete_role':
        $fid = (int)($data['faction_id'] ?? 0);
        $rid = (int)($data['role_id'] ?? 0);
        if (!factionUserHasPermission($db, $fid, $uid, 'manage_roles')) {
            jsonResponse(['success' => false, 'error' => 'Tidak memiliki izin menghapus role.'], 403);
        }
        $rStmt = $db->prepare('SELECT is_system FROM faction_roles WHERE id = :rid AND faction_id = :fid LIMIT 1');
        $rStmt->bindValue(':rid', $rid, SQLITE3_INTEGER);
        $rStmt->bindValue(':fid', $fid, SQLITE3_INTEGER);
        $rRow = $rStmt->execute()->fetchArray(SQLITE3_NUM);
        if (!$rRow) {
            jsonResponse(['success' => false, 'error' => 'Role tidak ditemukan.'], 404);
        }
        if ((int)$rRow[0] === 1) {
            jsonResponse(['success' => false, 'error' => 'Role sistem bawaan tidak boleh dihapus.'], 400);
        }
        $memRoleStmt = $db->prepare("SELECT id FROM faction_roles WHERE faction_id = :fid AND role_key = 'member' LIMIT 1");
        $memRoleStmt->bindValue(':fid', $fid, SQLITE3_INTEGER);
        $memRoleRow = $memRoleStmt->execute()->fetchArray(SQLITE3_NUM);
        if ($memRoleRow) {
            $reass = $db->prepare('UPDATE faction_members SET role_id = :mrid WHERE faction_id = :fid AND role_id = :rid');
            $reass->bindValue(':mrid', (int)$memRoleRow[0], SQLITE3_INTEGER);
            $reass->bindValue(':fid', $fid, SQLITE3_INTEGER);
            $reass->bindValue(':rid', $rid, SQLITE3_INTEGER);
            $reass->execute();
        }
        $del = $db->prepare('DELETE FROM faction_roles WHERE id = :rid AND faction_id = :fid AND is_system = 0');
        $del->bindValue(':rid', $rid, SQLITE3_INTEGER);
        $del->bindValue(':fid', $fid, SQLITE3_INTEGER);
        $del->execute();
        jsonResponse(['success' => true]);

    case 'assign_role':
        $fid = (int)($data['faction_id'] ?? 0);
        $targetUid = (int)($data['target_user_id'] ?? 0);
        $rid = (int)($data['role_id'] ?? 0);
        $res = assignFactionMemberRole($db, $fid, $uid, $targetUid, $rid);
        jsonResponse($res, !empty($res['success']) ? 200 : 400);

    case 'create_topic':
        $fid = (int)($data['faction_id'] ?? 0);
        $res = createFactionTopic($db, $fid, $uid, $data);
        jsonResponse($res, !empty($res['success']) ? 200 : 400);

    case 'update_topic':
        $fid = (int)($data['faction_id'] ?? 0);
        $tid = (int)($data['topic_id'] ?? 0);
        if (!factionUserHasPermission($db, $fid, $uid, 'manage_topics')) {
            jsonResponse(['success' => false, 'error' => 'Tidak memiliki izin mengubah topik.'], 403);
        }
        $ro = !empty($data['is_readonly']) ? 1 : 0;
        $sm = max(0, min(120, (int)($data['slow_mode_sec'] ?? 0)));
        $upd = $db->prepare('UPDATE faction_topics SET is_readonly = :ro, slow_mode_sec = :sm WHERE id = :tid AND faction_id = :fid');
        $upd->bindValue(':ro', $ro, SQLITE3_INTEGER);
        $upd->bindValue(':sm', $sm, SQLITE3_INTEGER);
        $upd->bindValue(':tid', $tid, SQLITE3_INTEGER);
        $upd->bindValue(':fid', $fid, SQLITE3_INTEGER);
        $upd->execute();
        jsonResponse(['success' => true]);

    case 'create_quest':
        $fid = (int)($data['faction_id'] ?? 0);
        if (!factionUserHasPermission($db, $fid, $uid, 'manage_quests')) {
            jsonResponse(['success' => false, 'error' => 'Tidak memiliki izin membuat misi faksi.'], 403);
        }
        $faction = getFactionById($db, $fid);
        if (!$faction) {
            jsonResponse(['success' => false, 'error' => 'Faksi tidak ditemukan.'], 404);
        }
        $ownerPerks = getUserTierPerks($db, max(1, (int)($faction['owner_id'] ?: $uid)));
        $questLimit = (int)($ownerPerks['faction_custom_quests'] ?? 2);
        $pk = getFactionPeriodKey();
        $qCntStmt = $db->prepare('SELECT COUNT(*) FROM faction_quests WHERE faction_id = :fid AND period_key = :pk AND is_custom = 1');
        $qCntStmt->bindValue(':fid', $fid, SQLITE3_INTEGER);
        $qCntStmt->bindValue(':pk', $pk, SQLITE3_TEXT);
        $qCnt = (int)$qCntStmt->execute()->fetchArray(SQLITE3_NUM)[0];
        if (!isSiteAdminUser($db, $uid) && $qCnt >= $questLimit) {
            jsonResponse(['success' => false, 'error' => "Batas misi kustom minggu ini ({$questLimit}) sudah tercapai."], 400);
        }
        $title = trim((string)($data['title'] ?? ''));
        $desc = trim((string)($data['description'] ?? ''));
        $targetVal = max(100, min(500000, (int)($data['target_value'] ?? 1000)));
        if (mb_strlen($title, 'UTF-8') < 3 || mb_strlen($title, 'UTF-8') > 60) {
            jsonResponse(['success' => false, 'error' => 'Judul misi harus 3–60 karakter.'], 400);
        }
        $qKey = 'custom_' . time() . '_' . random_int(10, 99);
        $rewardQle = min(150, max(30, (int)round($targetVal / 25)));
        $statRow = $db->prepare('SELECT COALESCE(total_fcp, 0) FROM faction_period_stats WHERE period_key = :pk AND faction_id = :fid LIMIT 1');
        $statRow->bindValue(':pk', $pk, SQLITE3_TEXT);
        $statRow->bindValue(':fid', $fid, SQLITE3_INTEGER);
        $sr = $statRow->execute()->fetchArray(SQLITE3_NUM);
        $curVal = $sr ? (int)$sr[0] : 0;

        $ins = $db->prepare('INSERT INTO faction_quests (faction_id, period_key, quest_key, title, description, target_value, current_value, reward_qle, is_custom, created_by) VALUES (:fid, :pk, :qk, :ti, :ds, :tv, :cv, :rq, 1, :cb)');
        $ins->bindValue(':fid', $fid, SQLITE3_INTEGER);
        $ins->bindValue(':pk', $pk, SQLITE3_TEXT);
        $ins->bindValue(':qk', $qKey, SQLITE3_TEXT);
        $ins->bindValue(':ti', $title, SQLITE3_TEXT);
        $ins->bindValue(':ds', mb_substr($desc, 0, 180, 'UTF-8'), SQLITE3_TEXT);
        $ins->bindValue(':tv', $targetVal, SQLITE3_INTEGER);
        $ins->bindValue(':cv', $curVal, SQLITE3_INTEGER);
        $ins->bindValue(':rq', $rewardQle, SQLITE3_INTEGER);
        $ins->bindValue(':cb', $uid, SQLITE3_INTEGER);
        $ins->execute();
        jsonResponse(['success' => true]);

    case 'claim_quest':
        $fid = (int)($data['faction_id'] ?? 0);
        $qKey = trim((string)($data['quest_key'] ?? ''));
        $res = claimFactionQuest($db, $fid, $uid, $qKey);
        jsonResponse($res, !empty($res['success']) ? 200 : 400);

    case 'toggle_shoutout':
        $fid = (int)($data['faction_id'] ?? 0);
        $postId = (int)($data['post_id'] ?? 0);
        if (!factionUserHasPermission($db, $fid, $uid, 'shoutout_feed')) {
            jsonResponse(['success' => false, 'error' => 'Tidak memiliki izin shoutout post.'], 403);
        }
        $pk = getFactionPeriodKey();
        $chk = $db->prepare('SELECT id FROM faction_feed_shoutouts WHERE faction_id = :fid AND post_id = :pid LIMIT 1');
        $chk->bindValue(':fid', $fid, SQLITE3_INTEGER);
        $chk->bindValue(':pid', $postId, SQLITE3_INTEGER);
        $ex = $chk->execute()->fetchArray(SQLITE3_NUM);
        if ($ex) {
            $del = $db->prepare('DELETE FROM faction_feed_shoutouts WHERE id = :id');
            $del->bindValue(':id', (int)$ex[0], SQLITE3_INTEGER);
            $del->execute();
            jsonResponse(['success' => true, 'shouted' => false]);
        }
        $perks = getUserTierPerks($db, $uid);
        $weeklyCap = max(1, (int)($perks['faction_shoutout_weekly'] ?? 0));
        $cntS = $db->prepare('SELECT COUNT(*) FROM faction_feed_shoutouts WHERE faction_id = :fid AND user_id = :uid AND period_key = :pk');
        $cntS->bindValue(':fid', $fid, SQLITE3_INTEGER);
        $cntS->bindValue(':uid', $uid, SQLITE3_INTEGER);
        $cntS->bindValue(':pk', $pk, SQLITE3_TEXT);
        $cnt = (int)$cntS->execute()->fetchArray(SQLITE3_NUM)[0];
        if (!isSiteAdminUser($db, $uid) && $cnt >= $weeklyCap) {
            jsonResponse(['success' => false, 'error' => "Kuota shoutout minggu ini ({$weeklyCap}) sudah penuh."], 400);
        }
        $ins = $db->prepare('INSERT INTO faction_feed_shoutouts (faction_id, post_id, user_id, period_key) VALUES (:fid, :pid, :uid, :pk)');
        $ins->bindValue(':fid', $fid, SQLITE3_INTEGER);
        $ins->bindValue(':pid', $postId, SQLITE3_INTEGER);
        $ins->bindValue(':uid', $uid, SQLITE3_INTEGER);
        $ins->bindValue(':pk', $pk, SQLITE3_TEXT);
        $ins->execute();
        jsonResponse(['success' => true, 'shouted' => true]);

    case 'update_branding':
        $fid = (int)($data['faction_id'] ?? 0);
        if (!factionUserHasPermission($db, $fid, $uid, 'edit_branding')) {
            jsonResponse(['success' => false, 'error' => 'Tidak memiliki izin mengubah branding faksi.'], 403);
        }
        $faction = getFactionById($db, $fid);
        if (!$faction) {
            jsonResponse(['success' => false, 'error' => 'Faksi tidak ditemukan.'], 404);
        }
        $color = sanitizeSolidHexColor((string)($data['accent_color'] ?? $faction['accent_color']), (string)$faction['accent_color']);
        $emblem = trim((string)($data['emblem_key'] ?? $faction['emblem_key']));
        if (!isset(getFactionEmblemCatalog()[$emblem])) {
            $emblem = (string)$faction['emblem_key'];
        }
        $desc = mb_substr(trim((string)($data['description'] ?? $faction['description'])), 0, 300, 'UTF-8');
        $upd = $db->prepare('UPDATE factions SET accent_color = :ac, emblem_key = :ek, description = :ds WHERE id = :fid');
        $upd->bindValue(':ac', $color, SQLITE3_TEXT);
        $upd->bindValue(':ek', $emblem, SQLITE3_TEXT);
        $upd->bindValue(':ds', $desc, SQLITE3_TEXT);
        $upd->bindValue(':fid', $fid, SQLITE3_INTEGER);
        $upd->execute();
        jsonResponse(['success' => true]);

    default:
        jsonResponse(['success' => false, 'error' => 'Aksi POST tidak dikenal.'], 400);
}
