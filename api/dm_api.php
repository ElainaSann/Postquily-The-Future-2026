<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

requirePostMethod();
$jsonPayload = readJsonInput();
requireAuthUser();
requireCsrfRequest($jsonPayload);

$uid = (int)$_SESSION['user_id'];

$krStmt = $db->prepare('SELECT is_kids_restricted FROM users WHERE id = :id LIMIT 1');
$krStmt->bindValue(':id', $uid, SQLITE3_INTEGER);
$krRow = $krStmt->execute()->fetchArray(SQLITE3_NUM);
$kidsRestricted = $krRow ? (int)$krRow[0] : 0;
if ($kidsRestricted) { echo json_encode(null); exit; }

// Check for active incoming ping for this user
$activePing = null;
$pingStmt = $db->prepare("
    SELECT p.id, p.sender_id, p.status, p.created_at,
           u.username AS sender_username, u.avatar_url AS sender_avatar
    FROM dm_pings p
    JOIN users u ON p.sender_id = u.id
    WHERE p.receiver_id = :u
      AND p.status = 'ringing'
      AND p.created_at >= datetime('now', '-30 seconds')
    ORDER BY p.id DESC
    LIMIT 1
");
if ($pingStmt) {
    $pingStmt->bindValue(':u', $uid, SQLITE3_INTEGER);
    $activePing = $pingStmt->execute()->fetchArray(SQLITE3_ASSOC);
}

$pingData = null;
if ($activePing) {
    $pingData = [
        'id' => (int)$activePing['id'],
        'sender_id' => (int)$activePing['sender_id'],
        'sender_username' => $activePing['sender_username'],
        'sender_avatar' => (string)($activePing['sender_avatar'] ?? ''),
        'created_at' => $activePing['created_at'],
        'link' => '../dm/?with=' . urlencode($activePing['sender_username'])
    ];
}

$stmt = $db->prepare('
    SELECT m.*, u.username AS sender_username, u.avatar_url AS sender_avatar
    FROM messages m 
    JOIN users u ON m.sender_id = u.id 
    WHERE m.receiver_id = :u AND m.is_read = 0 
    ORDER BY m.created_at DESC 
    LIMIT 1
');
$stmt->bindValue(':u', $uid, SQLITE3_INTEGER);
$dm = $stmt->execute()->fetchArray(SQLITE3_ASSOC);

if ($dm) {
    $db->exec("UPDATE messages SET is_read=1 WHERE id=" . (int)$dm['id']);
    
    $preview = $dm['content'];
    $isPing = (strcasecmp(trim($preview), '!ping') === 0);

    if ($isPing) {
        $message = '@' . $dm['sender_username'] . ' memanggil Anda (Ping!)';
    } elseif (strpos($preview, '[STICKER:') !== false) {
        $preview = 'mengirim stiker' . (trim(preg_replace('/\[STICKER:.+?\]/', '', $preview)) ? ': ' . trim(preg_replace('/\[STICKER:.+?\]/', '', $preview)) : '');
        $message = '@' . $dm['sender_username'] . ' ' . $preview;
    } elseif (strpos($preview, '[IMAGE:') !== false) {
        $preview = 'mengirim gambar' . (trim(preg_replace('/\[IMAGE:.+?\]/', '', $preview)) ? ': ' . trim(preg_replace('/\[IMAGE:.+?\]/', '', $preview)) : '');
        $message = '@' . $dm['sender_username'] . ' ' . $preview;
    } else {
        $message = '@' . $dm['sender_username'] . ' mengirim pesan: ' . substr($preview, 0, 50) . (strlen($preview) > 50 ? '...' : '');
    }
    
    echo json_encode([
        'id' => (int)$dm['id'],
        'message' => $message,
        'link' => '../dm/?with=' . urlencode($dm['sender_username']),
        'is_ping' => $isPing,
        'ping' => $pingData ?? ($isPing ? [
            'id' => 0,
            'sender_id' => (int)$dm['sender_id'],
            'sender_username' => $dm['sender_username'],
            'sender_avatar' => (string)($dm['sender_avatar'] ?? ''),
            'created_at' => $dm['created_at'],
            'link' => '../dm/?with=' . urlencode($dm['sender_username'])
        ] : null)
    ]);
} elseif ($pingData) {
    echo json_encode([
        'id' => 0,
        'message' => '@' . $pingData['sender_username'] . ' memanggil Anda (Ping!)',
        'link' => $pingData['link'],
        'is_ping' => true,
        'ping' => $pingData
    ]);
} else {
    echo json_encode(null);
}
