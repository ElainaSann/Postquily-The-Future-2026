<?php
require '../includes/config.php';
require '../includes/functions.php';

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
$stmt = $db->prepare('
    SELECT m.*, u.username AS sender_username 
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
    if (strpos($preview, '[STICKER:') !== false) {
        $preview = 'mengirim stiker' . (trim(preg_replace('/\[STICKER:.+?\]/', '', $preview)) ? ': ' . trim(preg_replace('/\[STICKER:.+?\]/', '', $preview)) : '');
    } elseif (strpos($preview, '[IMAGE:') !== false) {
        $preview = 'mengirim gambar' . (trim(preg_replace('/\[IMAGE:.+?\]/', '', $preview)) ? ': ' . trim(preg_replace('/\[IMAGE:.+?\]/', '', $preview)) : '');
    }
    
    echo json_encode([
        'id' => $dm['id'],
        'message' => '@' . $dm['sender_username'] . ' ' . (strpos($preview, 'mengirim') === 0 ? $preview : 'mengirim pesan: ' . substr($preview, 0, 50) . (strlen($preview) > 50 ? '...' : '')),
        'link' => '../dm/?with=' . urlencode($dm['sender_username'])
    ]);
} else {
    echo json_encode(null);
}
