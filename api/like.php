<?php
require '../includes/config.php';
require '../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

requirePostMethod();
$jsonPayload = readJsonInput();
requireAuthUser();
requireCsrfRequest($jsonPayload);

$p_id = (int)($_POST['like_post'] ?? $_POST['post_id'] ?? ($jsonPayload['like_post'] ?? ($jsonPayload['post_id'] ?? 0)));
$u_id = (int)$_SESSION['user_id'];
if ($p_id <= 0) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid post_id']);
    exit;
}

$ownerStmt = $db->prepare('SELECT user_id FROM posts WHERE id = :p');
$ownerStmt->bindValue(':p', $p_id, SQLITE3_INTEGER);
$ownerRow = $ownerStmt->execute()->fetchArray(SQLITE3_ASSOC);
if (!$ownerRow) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'Post not found']);
    exit;
}

$chkStmt = $db->prepare('SELECT id FROM likes WHERE post_id = :p AND user_id = :u');
$chkStmt->bindValue(':p', $p_id, SQLITE3_INTEGER);
$chkStmt->bindValue(':u', $u_id, SQLITE3_INTEGER);
$exists = $chkStmt->execute()->fetchArray(SQLITE3_ASSOC);

if ($exists) {
    $delStmt = $db->prepare('DELETE FROM likes WHERE post_id = :p AND user_id = :u');
    $delStmt->bindValue(':p', $p_id, SQLITE3_INTEGER);
    $delStmt->bindValue(':u', $u_id, SQLITE3_INTEGER);
    $delStmt->execute();
    $status = 'unliked';
} else {
    $stmt = $db->prepare('INSERT INTO likes (post_id, user_id) VALUES (:p,:u)');
    $stmt->bindValue(':p', $p_id, SQLITE3_INTEGER);
    $stmt->bindValue(':u', $u_id, SQLITE3_INTEGER);
    $stmt->execute();
    $status = 'liked';
    if (function_exists('recordUserQlAction')) {
        recordUserQlAction($db, $u_id, 'like');
    }
    $owner_id = (int)$ownerRow['user_id'];
    $postNotifUrl = function_exists('buildPostUrlById') ? buildPostUrlById($db, $p_id, '../') : "../post/?id=$p_id";
    sendNotification($db, $owner_id, $u_id, 'like', "@{$_SESSION['username']} liked your post.", $postNotifUrl);
}

$cntStmt = $db->prepare('SELECT COUNT(*) FROM likes WHERE post_id = :p');
$cntStmt->bindValue(':p', $p_id, SQLITE3_INTEGER);
$count = (int)$cntStmt->execute()->fetchArray(SQLITE3_NUM)[0];
echo json_encode(['status' => $status, 'count' => $count]);
