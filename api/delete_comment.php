<?php
require '../includes/config.php';
require '../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

requirePostMethod();
$jsonPayload = readJsonInput();
requireAuthUser();
requireCsrfRequest($jsonPayload);

$comment_id = (int)($_POST['comment_id'] ?? ($jsonPayload['comment_id'] ?? 0));

if ($comment_id <= 0) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'invalid_id']);
    exit;
}

$stmt = $db->prepare("SELECT c.user_id, COALESCE(u.role, 'user') AS owner_role FROM comments c LEFT JOIN users u ON c.user_id = u.id WHERE c.id = :id");
$stmt->bindValue(':id', $comment_id, SQLITE3_INTEGER);
$result = $stmt->execute()->fetchArray(SQLITE3_ASSOC);

if (!$result) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'not_found']);
    exit;
}

$perm = checkAndConsumeModerationPermission(
    $db,
    (int)$_SESSION['user_id'],
    (int)$result['user_id'],
    (string)($result['owner_role'] ?? 'user'),
    'comment',
    $comment_id,
    3,
    150
);

if (!$perm['allowed']) {
    http_response_code((int)$perm['http']);
    echo json_encode(['status' => $perm['status'], 'message' => $perm['error']]);
    exit;
}

$delete_replies = $db->prepare('DELETE FROM comments WHERE parent_id = :id');
$delete_replies->bindValue(':id', $comment_id, SQLITE3_INTEGER);
$delete_replies->execute();

$delete_comment = $db->prepare('DELETE FROM comments WHERE id = :id');
$delete_comment->bindValue(':id', $comment_id, SQLITE3_INTEGER);
$delete_comment->execute();

echo json_encode(['status' => 'deleted']);
exit;
