<?php
require '../includes/config.php';
require '../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

requirePostMethod();
$jsonPayload = readJsonInput();
requireAuthUser();
requireCsrfRequest($jsonPayload);

$p_id = (int)($_POST['bookmark'] ?? $_POST['post_id'] ?? ($jsonPayload['bookmark'] ?? ($jsonPayload['post_id'] ?? 0)));
$u_id = (int)$_SESSION['user_id'];
if ($p_id <= 0) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid post_id']);
    exit;
}

$pStmt = $db->prepare('SELECT id FROM posts WHERE id = :p');
$pStmt->bindValue(':p', $p_id, SQLITE3_INTEGER);
if (!$pStmt->execute()->fetchArray(SQLITE3_ASSOC)) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'Post not found']);
    exit;
}

$chkStmt = $db->prepare('SELECT id FROM bookmarks WHERE post_id = :p AND user_id = :u');
$chkStmt->bindValue(':p', $p_id, SQLITE3_INTEGER);
$chkStmt->bindValue(':u', $u_id, SQLITE3_INTEGER);
$exists = $chkStmt->execute()->fetchArray(SQLITE3_ASSOC);

if ($exists) {
    $delStmt = $db->prepare('DELETE FROM bookmarks WHERE post_id = :p AND user_id = :u');
    $delStmt->bindValue(':p', $p_id, SQLITE3_INTEGER);
    $delStmt->bindValue(':u', $u_id, SQLITE3_INTEGER);
    $delStmt->execute();
    $status = 'removed';
} else {
    $stmt = $db->prepare('INSERT INTO bookmarks (post_id, user_id) VALUES (:p,:u)');
    $stmt->bindValue(':p', $p_id, SQLITE3_INTEGER);
    $stmt->bindValue(':u', $u_id, SQLITE3_INTEGER);
    $stmt->execute();
    $status = 'saved';
}
echo json_encode(['status' => $status]);
