<?php
require '../includes/config.php';
require '../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

requirePostMethod();
$jsonPayload = readJsonInput();
requireAuthUser();
requireCsrfRequest($jsonPayload);

$following_id = (int)($_POST['follow_user'] ?? $_POST['user_id'] ?? ($jsonPayload['follow_user'] ?? ($jsonPayload['user_id'] ?? 0)));
$follower_id  = (int)$_SESSION['user_id'];
if ($following_id <= 0 || $following_id === $follower_id) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid target user']);
    exit;
}

$uStmt = $db->prepare('SELECT id FROM users WHERE id = :id');
$uStmt->bindValue(':id', $following_id, SQLITE3_INTEGER);
if (!$uStmt->execute()->fetchArray(SQLITE3_ASSOC)) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'User not found']);
    exit;
}

$chkStmt = $db->prepare('SELECT id FROM follows WHERE follower_id = :fer AND following_id = :fing');
$chkStmt->bindValue(':fer', $follower_id, SQLITE3_INTEGER);
$chkStmt->bindValue(':fing', $following_id, SQLITE3_INTEGER);
$exists = $chkStmt->execute()->fetchArray(SQLITE3_ASSOC);

if ($exists) {
    $delStmt = $db->prepare('DELETE FROM follows WHERE follower_id = :fer AND following_id = :fing');
    $delStmt->bindValue(':fer', $follower_id, SQLITE3_INTEGER);
    $delStmt->bindValue(':fing', $following_id, SQLITE3_INTEGER);
    $delStmt->execute();
    $status = 'unfollowed';
} else {
    $stmt = $db->prepare('INSERT INTO follows (follower_id, following_id) VALUES (:fer,:fing)');
    $stmt->bindValue(':fer', $follower_id, SQLITE3_INTEGER);
    $stmt->bindValue(':fing', $following_id, SQLITE3_INTEGER);
    $stmt->execute();
    sendNotification($db, $following_id, $follower_id, 'follow', "@{$_SESSION['username']} mulai mengikuti Anda!", "../profile/{$_SESSION['username']}");
    $status = 'followed';
}

echo json_encode(['status' => $status]);
