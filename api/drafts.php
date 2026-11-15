<?php
declare(strict_types=1);

require __DIR__ . '/../includes/config.php';
require __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

requirePostMethod();
$jsonPayload = readJsonInput();
$uid = requireAuthUser();
requireCsrfRequest($jsonPayload);

$input = is_array($jsonPayload) ? array_merge($_POST, $jsonPayload) : $_POST;
$action = (string)($input['action'] ?? '');
$postId = (int)($input['post_id'] ?? 0);

if ($postId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Post ID tidak valid.']);
    exit;
}

$stmt = $db->prepare('SELECT id, user_id, status FROM posts WHERE id = :id LIMIT 1');
$stmt->bindValue(':id', $postId, SQLITE3_INTEGER);
$post = $stmt->execute()?->fetchArray(SQLITE3_ASSOC);
if (!$post || (int)$post['user_id'] !== $uid) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Akses ditolak.']);
    exit;
}

if ($action === 'publish') {
    $nowUtc = gmdate('Y-m-d H:i:s');
    $up = $db->prepare("UPDATE posts SET status = 'published', scheduled_at = '', created_at = :now WHERE id = :id AND user_id = :u");
    $up->bindValue(':now', $nowUtc, SQLITE3_TEXT);
    $up->bindValue(':id', $postId, SQLITE3_INTEGER);
    $up->bindValue(':u', $uid, SQLITE3_INTEGER);
    $up->execute();
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'delete') {
    $del = $db->prepare("DELETE FROM posts WHERE id = :id AND user_id = :u AND status IN ('draft', 'scheduled')");
    $del->bindValue(':id', $postId, SQLITE3_INTEGER);
    $del->bindValue(':u', $uid, SQLITE3_INTEGER);
    $del->execute();
    echo json_encode(['success' => true]);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'error' => 'Invalid action']);
