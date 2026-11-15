<?php
require '../includes/config.php';
require '../includes/functions.php';

requirePostMethod();
$jsonPayload = readJsonInput();
requireAuthUser();
requireCsrfRequest($jsonPayload);

$referer = $_SERVER['HTTP_REFERER'] ?? '../index.php';
$input = is_array($jsonPayload) ? array_merge($_POST, $jsonPayload) : $_POST;

$post_id   = (int)($input['post_id'] ?? 0);
$parent_id = (!empty($input['parent_id']) && is_numeric($input['parent_id'])) ? (int)$input['parent_id'] : null;
$censored  = censorMessage((string)($input['comment_content'] ?? ''));

if ($post_id > 0 && trim($censored['text']) !== '') {
    $pStmt = $db->prepare('SELECT user_id FROM posts WHERE id = :p');
    $pStmt->bindValue(':p', $post_id, SQLITE3_INTEGER);
    $postRow = $pStmt->execute()->fetchArray(SQLITE3_ASSOC);
    if (!$postRow) {
        if ($jsonPayload !== null) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(404);
            echo json_encode(['status' => 'error', 'message' => 'Post not found']);
            exit;
        }
        header('Location: ' . $referer);
        exit;
    }

    $stmt = $db->prepare('INSERT INTO comments (post_id, user_id, parent_id, content) VALUES (:p,:u,:par,:c)');
    $stmt->bindValue(':p', $post_id, SQLITE3_INTEGER);
    $stmt->bindValue(':u', (int)$_SESSION['user_id'], SQLITE3_INTEGER);
    $stmt->bindValue(':par', $parent_id, $parent_id === null ? SQLITE3_NULL : SQLITE3_INTEGER);
    $stmt->bindValue(':c', $censored['text']);
    $stmt->execute();
    if (function_exists('recordUserQlAction')) {
        recordUserQlAction($db, (int)$_SESSION['user_id'], 'comment');
    }

    // Notify post owner
    $owner_id = (int)$postRow['user_id'];
    if ($owner_id && $owner_id !== (int)$_SESSION['user_id']) {
        $postNotifUrl = function_exists('buildPostUrlById') ? buildPostUrlById($db, $post_id, '../') : "../post/?id=$post_id";
        sendNotification($db, $owner_id, (int)$_SESSION['user_id'], 'comment',
            "@{$_SESSION['username']} commented on your post.",
            $postNotifUrl
        );
    }
}

if ($jsonPayload !== null) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'status' => 'ok',
        'success' => true,
        'post_id' => $post_id,
        'warned' => (bool)$censored['violation'],
    ]);
    exit;
}

$flag = $censored['violation'] ? '&warned_comment=1' : '';
// Redirect back to referer with anchor
$sep  = strpos($referer, '?') !== false ? '&' : '?';
header("Location: {$referer}{$sep}post_anchor={$post_id}{$flag}#post-{$post_id}");
exit;
