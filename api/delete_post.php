<?php
require '../includes/config.php';
require '../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

requirePostMethod();
$jsonPayload = readJsonInput();
requireAuthUser();
requireCsrfRequest($jsonPayload);

$post_id = (int)($_POST['post_id'] ?? ($jsonPayload['post_id'] ?? 0));
if ($post_id <= 0) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Post tidak valid.']);
    exit;
}

$pStmt = $db->prepare("SELECT p.user_id, COALESCE(u.role, 'user') AS owner_role FROM posts p LEFT JOIN users u ON p.user_id = u.id WHERE p.id = :pid");
$pStmt->bindValue(':pid', $post_id, SQLITE3_INTEGER);
$post = $pStmt->execute()->fetchArray(SQLITE3_ASSOC);
if (!$post) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'Post tidak ditemukan.']);
    exit;
}

$perm = checkAndConsumeModerationPermission(
    $db,
    (int)$_SESSION['user_id'],
    (int)$post['user_id'],
    (string)($post['owner_role'] ?? 'user'),
    'post',
    $post_id,
    3,
    150
);

if (!$perm['allowed']) {
    http_response_code((int)$perm['http']);
    echo json_encode(['status' => $perm['status'], 'message' => $perm['error']]);
    exit;
}

foreach ([
    'DELETE FROM posts WHERE id = :id',
    'DELETE FROM comments WHERE post_id = :id',
    'DELETE FROM likes WHERE post_id = :id',
    'DELETE FROM bookmarks WHERE post_id = :id',
    'DELETE FROM reposts WHERE post_id = :id',
] as $delSql) {
    $delStmt = $db->prepare($delSql);
    $delStmt->bindValue(':id', $post_id, SQLITE3_INTEGER);
    $delStmt->execute();
}

echo json_encode(['status' => 'deleted']);
