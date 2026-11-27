<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

requirePostMethod();
$jsonPayload = readJsonInput();
requireAuthUser();
requireCsrfRequest($jsonPayload);

$uid = (int)$_SESSION['user_id'];

// Kids restriction check
$krStmt = $db->prepare('SELECT is_kids_restricted FROM users WHERE id = :id LIMIT 1');
$krStmt->bindValue(':id', $uid, SQLITE3_INTEGER);
$krRow = $krStmt->execute()->fetchArray(SQLITE3_NUM);
$kidsRestricted = $krRow ? (int)$krRow[0] : 0;
if ($kidsRestricted) {
    echo json_encode(['success' => false, 'error' => 'Kids restriction active']);
    exit;
}

$action = trim((string)($jsonPayload['action'] ?? $_POST['action'] ?? 'check'));

if ($action === 'respond') {
    $pingId = (int)($jsonPayload['ping_id'] ?? $_POST['ping_id'] ?? 0);
    $response = strtolower(trim((string)($jsonPayload['response'] ?? $_POST['response'] ?? '')));
    if ($pingId <= 0 || !in_array($response, ['accept', 'reject', 'accepted', 'rejected'], true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid parameters']);
        exit;
    }

    $newStatus = in_array($response, ['accept', 'accepted'], true) ? 'accepted' : 'rejected';
    $stmt = $db->prepare("UPDATE dm_pings SET status = :st WHERE id = :id AND receiver_id = :u");
    $stmt->bindValue(':st', $newStatus, SQLITE3_TEXT);
    $stmt->bindValue(':id', $pingId, SQLITE3_INTEGER);
    $stmt->bindValue(':u', $uid, SQLITE3_INTEGER);
    $stmt->execute();

    echo json_encode([
        'success' => true,
        'ping_id' => $pingId,
        'status' => $newStatus
    ]);
    exit;
}

// Default action: check active incoming ping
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
$pingStmt->bindValue(':u', $uid, SQLITE3_INTEGER);
$activePing = $pingStmt->execute()->fetchArray(SQLITE3_ASSOC);

if ($activePing) {
    echo json_encode([
        'success' => true,
        'has_ping' => true,
        'ping' => [
            'id' => (int)$activePing['id'],
            'sender_id' => (int)$activePing['sender_id'],
            'sender_username' => $activePing['sender_username'],
            'sender_avatar' => (string)($activePing['sender_avatar'] ?? ''),
            'created_at' => $activePing['created_at'],
            'link' => '../dm/?with=' . urlencode($activePing['sender_username'])
        ]
    ]);
} else {
    echo json_encode([
        'success' => true,
        'has_ping' => false,
        'ping' => null
    ]);
}
exit;
