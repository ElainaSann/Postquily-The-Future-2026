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

if ($action === 'create') {
    $res = createBookmarkFolder($db, $uid, (string)($input['name'] ?? ''));
    if (empty($res['success'])) {
        http_response_code((int)($res['http'] ?? 400));
    }
    echo json_encode($res);
    exit;
}

if ($action === 'delete') {
    $folderId = (int)($input['folder_id'] ?? 0);
    $res = deleteBookmarkFolder($db, $uid, $folderId);
    if (empty($res['success'])) {
        http_response_code((int)($res['http'] ?? 400));
    }
    echo json_encode($res);
    exit;
}

if ($action === 'assign') {
    $postId = (int)($input['post_id'] ?? 0);
    $rawFid = $input['folder_id'] ?? null;
    $folderId = ($rawFid === '' || $rawFid === null || (int)$rawFid <= 0) ? null : (int)$rawFid;
    $res = assignBookmarkToFolder($db, $uid, $postId, $folderId);
    if (empty($res['success'])) {
        http_response_code((int)($res['http'] ?? 400));
    }
    echo json_encode($res);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'error' => 'Invalid action']);
